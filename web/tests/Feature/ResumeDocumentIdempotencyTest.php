<?php

namespace Tests\Feature;

use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\ResumeDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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
}
