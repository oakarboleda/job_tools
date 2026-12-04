<?php

namespace Tests\Feature;

use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesJobPostings;
use Tests\TestCase;

class ApplicationTrackerTest extends TestCase
{
    use MakesJobPostings;
    use RefreshDatabase;

    public function test_tracker_only_lists_the_current_users_applications(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        JobApplication::create(['user_id' => $user->id, 'job_posting_id' => $this->makeJob()->id, 'status' => 'applied']);
        JobApplication::create(['user_id' => $other->id, 'job_posting_id' => $this->makeJob()->id, 'status' => 'applied']);

        $this->actingAs($user)->get('/tracker')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tracker/Index')
                ->has('applications', 1)
            );
    }

    public function test_status_filter_limits_the_list(): void
    {
        $user = User::factory()->create();

        JobApplication::create(['user_id' => $user->id, 'job_posting_id' => $this->makeJob()->id, 'status' => 'interviewing']);
        JobApplication::create(['user_id' => $user->id, 'job_posting_id' => $this->makeJob()->id, 'status' => 'offer']);

        $this->actingAs($user)->get('/tracker?status=offer')
            ->assertInertia(fn (Assert $page) => $page
                ->has('applications', 1)
                ->where('statusFilter', 'offer')
            );
    }

    public function test_changing_status_to_applied_sets_applied_at(): void
    {
        $user = User::factory()->create();
        $application = JobApplication::create([
            'user_id' => $user->id,
            'job_posting_id' => $this->makeJob()->id,
            'status' => 'saved',
        ]);

        $this->actingAs($user)
            ->patch("/tracker/{$application->id}/status", ['status' => 'applied'])
            ->assertRedirect();

        $application->refresh();
        $this->assertSame('applied', $application->status);
        $this->assertNotNull($application->applied_at);
    }

    public function test_notes_are_trimmed_and_saved(): void
    {
        $user = User::factory()->create();
        $application = JobApplication::create([
            'user_id' => $user->id,
            'job_posting_id' => $this->makeJob()->id,
            'status' => 'applied',
        ]);

        $this->actingAs($user)
            ->patch("/tracker/{$application->id}/notes", ['notes' => '  Recruiter: Sam  '])
            ->assertRedirect();

        $this->assertSame('Recruiter: Sam', $application->fresh()->notes);
    }

    public function test_users_cannot_modify_another_users_application(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $application = JobApplication::create([
            'user_id' => $owner->id,
            'job_posting_id' => $this->makeJob()->id,
            'status' => 'applied',
        ]);

        $this->actingAs($intruder)
            ->patch("/tracker/{$application->id}/status", ['status' => 'rejected'])
            ->assertForbidden();

        $this->actingAs($intruder)
            ->delete("/tracker/{$application->id}")
            ->assertForbidden();

        $this->assertSame('applied', $application->fresh()->status);
    }

    public function test_removing_an_application_deletes_it(): void
    {
        $user = User::factory()->create();
        $application = JobApplication::create([
            'user_id' => $user->id,
            'job_posting_id' => $this->makeJob()->id,
            'status' => 'saved',
        ]);

        $this->actingAs($user)->delete("/tracker/{$application->id}")->assertRedirect();

        $this->assertDatabaseMissing('job_applications', ['id' => $application->id]);
    }
}
