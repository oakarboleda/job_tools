<?php

namespace Tests\Feature;

use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\User;
use App\Services\ApplicationService;
use App\Services\JobIdentityResolver;
use App\Services\JobIngestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobIdentityResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_prefers_ats_and_external_id_over_url(): void
    {
        $existing = JobPosting::query()->create([
            'source' => 'Ashby',
            'ats' => 'ashby',
            'external_id' => 'job-123',
            'requisition_id' => 'job-123',
            'title' => 'Engineer',
            'company' => 'Acme',
            'company_normalized' => 'acme',
            'url' => 'https://jobs.ashbyhq.com/acme/old',
            'url_hash' => JobPosting::hashUrl('https://jobs.ashbyhq.com/acme/old'),
            'first_seen_at' => now()->subDay(),
            'last_seen_at' => now()->subDay(),
            'is_active' => true,
        ]);

        $resolver = app(JobIdentityResolver::class);
        $resolved = $resolver->resolve([
            'url' => 'https://jobs.ashbyhq.com/acme/new?utm_source=x',
            'title' => 'Engineer',
            'company' => 'Acme',
            'ats' => 'ashby',
            'external_id' => 'job-123',
        ]);

        $this->assertFalse($resolved['created']);
        $this->assertFalse($resolved['ambiguous']);
        $this->assertSame($existing->id, $resolved['posting']?->id);
        $this->assertNotNull($resolved['posting']?->source_urls);
    }

    public function test_scraper_refresh_preserves_application_history(): void
    {
        $user = User::factory()->create();
        $posting = JobPosting::query()->create([
            'source' => 'Extension',
            'title' => 'Engineer',
            'company' => 'Acme',
            'company_normalized' => 'acme',
            'url' => 'https://example.com/jobs/1',
            'url_hash' => JobPosting::hashUrl('https://example.com/jobs/1'),
            'description' => 'Short',
            'first_seen_at' => now()->subDays(3),
            'last_seen_at' => now()->subDays(3),
            'is_active' => true,
        ]);

        $application = JobApplication::query()->create([
            'user_id' => $user->id,
            'job_posting_id' => $posting->id,
            'status' => 'applied',
            'notes' => 'Spoke with recruiter',
            'applied_at' => now()->subDay(),
            'required_qualifications' => 'User captured quals',
        ]);

        app(JobIngestionService::class)->ingestNormalizedJobs([[
            'source' => 'Ashby',
            'title' => 'Engineer',
            'company' => 'Acme',
            'url' => 'https://example.com/jobs/1',
            'description' => 'A much longer scraped description that should enrich the posting without touching the application.',
        ]]);

        $application->refresh();
        $posting->refresh();

        $this->assertSame('applied', $application->status);
        $this->assertSame('Spoke with recruiter', $application->notes);
        $this->assertSame('User captured quals', $application->required_qualifications);
        $this->assertNotNull($application->applied_at);
        $this->assertSame($posting->first_seen_at->toDateString(), now()->subDays(3)->toDateString());
        $this->assertStringContainsString('much longer scraped description', (string) $posting->description);
    }

    public function test_extension_capture_is_scoped_to_user(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $result = app(ApplicationService::class)->captureFromExtension($owner, [
            'url' => 'https://example.com/jobs/private-1',
            'company' => 'Acme',
            'role' => 'Engineer',
            'status' => 'saved',
            'id' => 'local-1',
        ]);

        $this->assertNotNull($result['application']);
        $this->assertSame($owner->id, $result['application']->user_id);

        $this->assertNull(
            JobApplication::query()
                ->where('user_id', $other->id)
                ->where('job_posting_id', $result['posting']->id)
                ->first()
        );
    }
}
