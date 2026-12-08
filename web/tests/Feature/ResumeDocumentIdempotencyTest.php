<?php

namespace Tests\Feature;

use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\ResumeDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ResumeDocumentIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_generation_id_does_not_create_duplicate_rows(): void
    {
        $user = User::factory()->create();
        $posting = JobPosting::query()->create([
            'source' => 'Test',
            'title' => 'Engineer',
            'company' => 'Acme',
            'url' => 'https://example.com/jobs/resume-1',
            'url_hash' => JobPosting::hashUrl('https://example.com/jobs/resume-1'),
            'first_seen_at' => now(),
            'last_seen_at' => now(),
            'is_active' => true,
        ]);
        $application = JobApplication::query()->create([
            'user_id' => $user->id,
            'job_posting_id' => $posting->id,
            'status' => 'saved',
        ]);

        $generationId = (string) Str::uuid();

        $first = ResumeDocument::query()->firstOrCreate(
            ['generation_id' => $generationId],
            [
                'user_id' => $user->id,
                'job_application_id' => $application->id,
                'version_label' => 'v2026.12.08.1',
                'status' => ResumeDocument::STATUS_PENDING,
            ]
        );

        $second = ResumeDocument::query()->firstOrCreate(
            ['generation_id' => $generationId],
            [
                'user_id' => $user->id,
                'job_application_id' => $application->id,
                'version_label' => 'v2026.12.08.2',
                'status' => ResumeDocument::STATUS_PENDING,
            ]
        );

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, ResumeDocument::query()->count());
        $this->assertSame('saved', $application->fresh()->status);
    }

    public function test_profile_resume_preserves_selected_bullets_scores_and_ownership(): void
    {
        config(['inertia.ssr.enabled' => false]);
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $posting = JobPosting::query()->create([
            'source' => 'Test',
            'title' => 'Engineer',
            'company' => 'Acme',
            'url' => 'https://example.com/jobs/profile-resume',
            'url_hash' => JobPosting::hashUrl('https://example.com/jobs/profile-resume'),
            'first_seen_at' => now(),
            'last_seen_at' => now(),
            'is_active' => true,
        ]);
        $this->actingAs($owner)->post("/jobs/{$posting->id}/resume")->assertRedirect();
        $application = $owner->jobApplications()->sole();
        $this->assertSame($posting->id, $application->job_posting_id);
        $this->assertSame('saved', $application->status);
        $application->update(['status' => 'interviewing']);
        $this->post("/jobs/{$posting->id}/resume")->assertRedirect("/applications/{$application->id}/resume");
        $this->assertSame('interviewing', $application->fresh()->status);

        $library = [
            'jobTitles' => [], 'keywords' => [], 'bulletKeywords' => [],
            'skills' => [
                ['skillId' => 'php', 'skill' => 'PHP', 'verified' => 'yes'],
                ['skillId' => 'unverified', 'skill' => 'Unverified skill'],
            ],
            'summaries' => [['summaryId' => 'summary', 'summary' => 'Built reporting tools <safely>.', 'status' => 'approved']],
            'employment' => [
                ['employerId' => 'role', 'company' => 'Previous employer'],
                ['employerId' => 'another-role', 'company' => 'Earlier employer'],
            ],
            'bullets' => [
                ['bulletId' => 'first', 'employerId' => 'role', 'existingBullet' => 'Built reports.', 'status' => 'approved'],
                ['bulletId' => 'second', 'employerId' => 'another-role', 'existingBullet' => 'Built dashboards.', 'status' => 'approved'],
            ],
        ];
        $this->actingAs($owner)->put('/profile/library', ['library' => $library])->assertSessionHasNoErrors();
        $bullet = $owner->profileBullets()->where('existing_bullet', 'Built reports.')->firstOrFail();
        $url = "/applications/{$application->id}/resume/profile";
        $payload = ['generationId' => (string) Str::uuid(), 'bullets' => [['id' => $bullet->id, 'score' => 18.25]]];

        $response = $this->postJson($url, $payload)->assertOk()
            ->assertJsonPath('document.bullets.0.text', 'Built reports.')
            ->assertJsonPath('document.bullets.0.score', 18.25);
        $documentUrl = $response->json('document.url');
        $bullet->update(['existing_bullet' => 'Rewrote reports.']);
        $owner->profileEmployments()->where('company', 'Earlier employer')->update(['company' => 'Renamed employer']);
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('document.bullets.0.text', 'Built reports.');
        $this->assertDatabaseCount('resume_documents', 1);
        $this->get($documentUrl)->assertInertia(fn (Assert $page) => $page
            ->component('Profile/ResumeDocument')
            ->where('title', 'Engineer')
            ->where('documentHtml', fn (string $html): bool => str_contains($html, 'Earlier employer')
                && str_contains($html, 'Built reports.')
                && str_contains($html, 'Built reporting tools &lt;safely&gt;.')
                && str_contains($html, 'PHP')
                && ! str_contains($html, 'Unverified skill')
                && ! str_contains($html, 'Built dashboards.'))
            ->etc());
        $this->get('/profile')->assertInertia(fn (Assert $page) => $page
            ->has('documents', 1)->where('documents.0.bullets.0.score', 18.25)->etc());
        $this->get("/applications/{$application->id}/resume")->assertInertia(fn (Assert $page) => $page
            ->has('documents', 1)->where('documents.0.bullets.0.text', 'Built reports.')->etc());

        $this->postJson($url, ['generationId' => (string) Str::uuid(), 'bullets' => []])
            ->assertOk()->assertJsonPath('document.bullets', []);

        $this->get('/resume-settings')->assertRedirect('/resumes');
        $this->get('/resumes')->assertInertia(fn (Assert $page) => $page
            ->component('Resumes/Index')->has('documents', 2)
            ->where('documents.0.positionId', $posting->id)
            ->where('documents.1.positionId', $posting->id)
            ->where('documents.0.prepareUrl', "/applications/{$application->id}/resume")
            ->etc());
        $this->get('/resumes/settings')->assertInertia(fn (Assert $page) => $page
            ->component('ResumeSettings/Edit')->etc());

        $otherApplication = $other->jobApplications()->create(['job_posting_id' => $posting->id, 'status' => 'saved']);
        $this->actingAs($other)->get($documentUrl)->assertNotFound();
        $this->get('/profile')->assertInertia(fn (Assert $page) => $page->has('documents', 0)->etc());
        $this->get('/resumes')->assertInertia(fn (Assert $page) => $page->has('documents', 0)->etc());
        $payload['generationId'] = (string) Str::uuid();
        $this->postJson("/applications/{$otherApplication->id}/resume/profile", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('bullets');
    }
}
