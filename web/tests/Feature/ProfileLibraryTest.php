<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ProfileLibraryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileLibraryTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_merges_all_sections_and_fills_empty_contact_fields(): void
    {
        $user = User::factory()->create();
        $user->applicantProfile()->create(['first_name' => 'Existing']);
        Storage::fake('profile-resumes');
        config([
            'services.resume_import.provider' => 'openai',
            'services.openai.key' => 'test-key',
            'services.openai.base_url' => 'https://parser.example.test/v1',
            'inertia.ssr.enabled' => false,
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://parser.example.test/v1/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => file_get_contents(base_path('tests/Fixtures/profile-resume-structure.json'))]]],
        ])]);

        for ($index = 0; $index < 2; $index++) {
            $this->actingAs($user)->post('/profile/resumes', ['resume' => $this->resume()])
                ->assertSessionHasNoErrors()
                ->assertRedirect('/profile');
        }

        $library = app(ProfileLibraryService::class)->load($user);
        $this->assertSame([
            'jobTitles' => 1, 'keywords' => 1, 'skills' => 1, 'employment' => 1,
            'bullets' => 1, 'bulletKeywords' => 1, 'summaries' => 1, 'resumeHistory' => 0,
        ], array_map('count', $library));
        $this->assertSame('yes', $library['skills'][0]['verified']);
        $this->assertSame('yes', $library['jobTitles'][0]['approved']);
        $this->assertSame('approved', $library['bullets'][0]['status']);
        $this->assertSame('approved', $library['bulletKeywords'][0]['mappingStatus']);
        $this->assertSame('Reporting', $library['bulletKeywords'][0]['keyword']);
        $this->assertTrue(Str::isUlid($library['employment'][0]['employerId']));
        $this->assertSame($library['employment'][0]['employerId'], $library['bullets'][0]['employerId']);
        $this->assertSame($library['bullets'][0]['bulletId'], $library['bulletKeywords'][0]['bulletId']);
        $this->assertSame($library['keywords'][0]['id'], $library['bulletKeywords'][0]['keywordId']);
        $this->assertDatabaseHas('applicant_profiles', [
            'user_id' => $user->id, 'first_name' => 'Existing', 'last_name' => 'Lovelace', 'email' => 'ada@example.org',
        ]);

        $import = $user->profileResumeImports()->firstOrFail();
        $this->assertSame('completed', $import->status);
        $this->assertSame(hash('sha256', trim(file_get_contents($this->resume()->getPathname()))), $import->extracted_text_hash);
        Storage::disk('profile-resumes')->assertExists($import->storage_path);
        $this->get('/profile')->assertInertia(fn (Assert $page) => $page
            ->component('Profile/Edit')->where('profile.lastName', 'Lovelace')
            ->has('imports', 2)->where('imports.0.original_filename', 'profile-resume.txt')
            ->missing('imports.0.storage_path')->where('library.skills.0.skill', 'PHP'));
    }

    public function test_imports_are_visible_only_to_the_owner_and_guests_cannot_upload(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $record = $owner->profileResumeImports()->create([
            'original_filename' => 'private.txt', 'storage_path' => $owner->id.'/private.txt',
            'mime' => 'text/plain', 'status' => 'completed',
        ]);

        $this->post('/profile/resumes', ['resume' => $this->resume()])->assertRedirect('/login');
        $this->actingAs($other)->get('/profile')->assertInertia(fn (Assert $page) => $page
            ->component('Profile/Edit')->has('imports', 0)->etc());
        $this->delete('/profile/resumes/'.$record->id)->assertNotFound();
        $this->assertSame('completed', $record->fresh()->status);
    }

    public function test_owner_can_dismiss_failed_resume_imports(): void
    {
        $user = User::factory()->create();
        Storage::fake('profile-resumes');
        $path = $user->id.'/failed.txt';
        Storage::disk('profile-resumes')->put($path, 'resume');
        $failed = $user->profileResumeImports()->create([
            'original_filename' => 'failed.txt', 'storage_path' => $path,
            'mime' => 'text/plain', 'status' => 'failed', 'error' => 'Import failed.',
        ]);
        $completed = $user->profileResumeImports()->create([
            'original_filename' => 'ok.txt', 'storage_path' => $user->id.'/ok.txt',
            'mime' => 'text/plain', 'status' => 'completed',
        ]);

        $this->actingAs($user)->delete('/profile/resumes/'.$completed->id)->assertNotFound();
        $this->assertDatabaseHas('profile_resume_imports', ['id' => $completed->id]);

        $this->actingAs($user)->from('/profile')->delete('/profile/resumes/'.$failed->id)
            ->assertRedirect('/profile');
        $this->assertDatabaseMissing('profile_resume_imports', ['id' => $failed->id]);
        Storage::disk('profile-resumes')->assertMissing($path);
    }

    public function test_missing_api_key_records_a_clear_failure_without_writing_library_rows(): void
    {
        $user = User::factory()->create();
        Storage::fake('profile-resumes');
        config(['services.resume_import.provider' => 'openai', 'services.openai.key' => null]);
        Http::preventStrayRequests();

        $message = 'Resume import requires OPENAI_API_KEY to be configured.';
        $this->actingAs($user)->from('/profile')->post('/profile/resumes', ['resume' => $this->resume()])
            ->assertRedirect('/profile')->assertSessionHasErrors(['resume' => $message]);

        $this->assertDatabaseHas('profile_resume_imports', ['user_id' => $user->id, 'status' => 'failed', 'error' => $message]);
        $this->assertDatabaseCount('profile_skills', 0);
        $this->assertDatabaseCount('applicant_profiles', 0);
    }

    public function test_put_persists_edits_with_stable_ids_and_clears_removed_relationships(): void
    {
        $user = User::factory()->create();
        $libraries = app(ProfileLibraryService::class);
        $empty = $libraries->load($user);
        $skill = $user->profileSkills()->create([
            'skill' => 'PHP', 'category' => '', 'last_used' => '', 'verified' => 'yes', 'source' => '', 'review_notes' => '',
        ]);
        $library = $libraries->load($user);
        $version = $libraries->version($library);
        $library['skills'][0]['category'] = 'Backend';
        $library['employment'] = [['employerId' => 'new-employer', 'company' => 'Analytical Engines']];
        $library['bullets'] = [['bulletId' => 'new-bullet', 'employerId' => 'new-employer', 'existingBullet' => 'Wrote reports.']];
        $library['keywords'] = [['id' => 'new-keyword', 'primaryKeyword' => 'Reporting']];
        $library['bulletKeywords'] = [['bulletId' => 'new-bullet', 'keywordId' => 'new-keyword', 'keyword' => 'Reporting']];

        $this->actingAs($user)->put('/profile/library', ['library' => $library, 'version' => $version])
            ->assertSessionHasNoErrors()->assertRedirect('/profile');

        $saved = $libraries->load($user);
        $this->assertSame($skill->id, $saved['skills'][0]['skillId']);
        $this->assertSame('Backend', $saved['skills'][0]['category']);
        $this->assertSame($saved['employment'][0]['employerId'], $saved['bullets'][0]['employerId']);
        $this->assertSame($saved['bullets'][0]['bulletId'], $saved['bulletKeywords'][0]['bulletId']);
        $this->assertSame('Reporting', $saved['bulletKeywords'][0]['keyword']);

        $this->from('/profile')->put('/profile/library', ['library' => $empty, 'version' => $version])
            ->assertSessionHasErrors('library');
        $this->assertSame($saved, $libraries->load($user));

        $this->put('/profile/library', ['library' => $empty, 'version' => $libraries->version($saved)])
            ->assertSessionHasNoErrors()->assertRedirect('/profile');
        $this->assertSame($empty, $libraries->load($user));
    }

    public function test_load_returns_employment_newest_first_by_dates(): void
    {
        $user = User::factory()->create();
        $user->profileEmployments()->create([
            'company' => 'Older', 'original_title' => 'Engineer', 'start' => '2019', 'end' => '2021',
            'location' => '', 'employment_type' => '', 'source' => '', 'status' => 'approved',
            'documentation' => '', 'review_notes' => '',
        ]);
        $user->profileEmployments()->create([
            'company' => 'Current', 'original_title' => 'Lead', 'start' => '2024', 'end' => 'Present',
            'location' => '', 'employment_type' => '', 'source' => '', 'status' => 'approved',
            'documentation' => '', 'review_notes' => '',
        ]);
        $user->profileEmployments()->create([
            'company' => 'Mid', 'original_title' => 'Senior', 'start' => '2022', 'end' => '2023',
            'location' => '', 'employment_type' => '', 'source' => '', 'status' => 'approved',
            'documentation' => '', 'review_notes' => '',
        ]);

        $companies = array_column(app(ProfileLibraryService::class)->load($user)['employment'], 'company');

        $this->assertSame(['Current', 'Mid', 'Older'], $companies);
    }

    public function test_put_rejects_references_to_another_users_library(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $libraries = app(ProfileLibraryService::class);
        $source = array_replace($libraries->load($owner), [
            'employment' => [['employerId' => 'temp', 'company' => 'Private employer']],
        ]);
        $this->actingAs($owner)->put('/profile/library', ['library' => $source])->assertSessionHasNoErrors();

        $employerId = $libraries->load($owner)['employment'][0]['employerId'];
        $forged = array_replace($libraries->load($other), [
            'bullets' => [['bulletId' => 'temp', 'employerId' => $employerId, 'existingBullet' => 'Foreign bullet']],
        ]);
        $this->actingAs($other)->from('/profile')->put('/profile/library', ['library' => $forged])
            ->assertSessionHasErrors('bullets.0.employerId');

        $this->assertDatabaseCount('profile_bullets', 0);
        $this->assertDatabaseHas('profile_employments', ['id' => $employerId, 'user_id' => $owner->id]);
    }

    private function resume(): UploadedFile
    {
        return new UploadedFile(base_path('tests/Fixtures/profile-resume.txt'), 'profile-resume.txt', test: true);
    }
}
