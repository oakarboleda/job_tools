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
        $application = $owner->jobApplications()->create(['job_posting_id' => $posting->id, 'status' => 'saved']);
        $library = [
            'jobTitles' => [], 'skills' => [], 'keywords' => [], 'summaries' => [], 'bulletKeywords' => [],
            'employment' => [['employerId' => 'role', 'company' => 'Previous employer']],
            'bullets' => [['bulletId' => 'first', 'employerId' => 'role', 'existingBullet' => 'Built reports.', 'status' => 'approved']],
        ];
        $this->actingAs($owner)->put('/profile/library', ['library' => $library])->assertSessionHasNoErrors();
        $bullet = $owner->profileBullets()->firstOrFail();
        $url = "/applications/{$application->id}/resume/profile";
        $payload = ['generationId' => (string) Str::uuid(), 'bullets' => [['id' => $bullet->id, 'score' => 18.25]]];

        $response = $this->postJson($url, $payload)->assertOk()
            ->assertJsonPath('document.bullets.0.text', 'Built reports.')
            ->assertJsonPath('document.bullets.0.score', 18.25);
        $documentUrl = $response->json('document.url');
        $bullet->update(['existing_bullet' => 'Rewrote reports.']);
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('document.bullets.0.text', 'Built reports.');
        $this->assertDatabaseCount('resume_documents', 1);
        $this->get($documentUrl)->assertInertia(fn (Assert $page) => $page
            ->component('Profile/ResumeDocument')->where('snapshot.bullets.0.text', 'Built reports.')->etc());
        $this->get('/profile')->assertInertia(fn (Assert $page) => $page
            ->has('documents', 1)->where('documents.0.bullets.0.score', 18.25)->etc());
        $this->get("/applications/{$application->id}/resume")->assertInertia(fn (Assert $page) => $page
            ->has('documents', 1)->where('documents.0.bullets.0.text', 'Built reports.')->etc());

        $otherApplication = $other->jobApplications()->create(['job_posting_id' => $posting->id, 'status' => 'saved']);
        $this->actingAs($other)->get($documentUrl)->assertNotFound();
        $this->get('/profile')->assertInertia(fn (Assert $page) => $page->has('documents', 0)->etc());
        $payload['generationId'] = (string) Str::uuid();
        $this->postJson("/applications/{$otherApplication->id}/resume/profile", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('bullets');
    }
}
