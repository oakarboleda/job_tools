<?php

namespace Tests\Feature;

use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\User;
use App\Services\ProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExtensionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_autofill_returns_only_profile_fields(): void
    {
        $user = User::factory()->create();
        app(ProfileService::class)->upsert($user, [
            'firstName' => 'Ada',
            'lastName' => 'Lovelace',
            'email' => 'ada@example.com',
            'phone' => '555-0100',
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/profile/autofill');

        $response->assertOk()
            ->assertJsonPath('profile.firstName', 'Ada')
            ->assertJsonPath('profile.email', 'ada@example.com')
            ->assertJsonMissingPath('profile.password');
    }

    public function test_application_show_forbids_other_users(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $posting = JobPosting::query()->create([
            'source' => 'Test',
            'title' => 'Engineer',
            'company' => 'Acme',
            'url' => 'https://example.com/jobs/2',
            'url_hash' => JobPosting::hashUrl('https://example.com/jobs/2'),
            'first_seen_at' => now(),
            'last_seen_at' => now(),
            'is_active' => true,
        ]);
        $application = JobApplication::query()->create([
            'user_id' => $owner->id,
            'job_posting_id' => $posting->id,
            'status' => 'saved',
        ]);

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/applications/'.$application->id)->assertForbidden();
    }

    public function test_import_retries_are_idempotent_by_local_id(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $payload = [
            'jobs' => [[
                'id' => 'local-abc',
                'url' => 'https://example.com/jobs/import-1',
                'company' => 'Acme',
                'role' => 'Engineer',
                'status' => 'Saved',
            ]],
            'applicant' => [
                'firstName' => 'Ada',
                'email' => 'ada@example.com',
            ],
        ];

        $this->postJson('/api/v1/import', $payload)->assertCreated();
        $this->postJson('/api/v1/import', $payload)->assertCreated();

        $this->assertSame(1, JobApplication::query()->where('user_id', $user->id)->count());
        $this->assertSame(1, JobPosting::query()->count());
        $this->assertDatabaseHas('applicant_profiles', [
            'user_id' => $user->id,
            'first_name' => 'Ada',
        ]);
        $this->assertDatabaseHas('extension_import_items', [
            'user_id' => $user->id,
            'local_id' => 'local-abc',
        ]);
    }

    public function test_capture_creates_application(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/jobs/capture', [
            'url' => 'https://example.com/jobs/capture-1',
            'company' => 'Acme',
            'role' => 'Engineer',
            'status' => 'saved',
        ]);

        $response->assertCreated()
            ->assertJsonPath('ambiguous', false);

        $this->assertSame(1, JobApplication::query()->where('user_id', $user->id)->count());
    }
}
