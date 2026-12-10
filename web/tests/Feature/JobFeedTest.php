<?php

namespace Tests\Feature;

use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesJobPostings;
use Tests\TestCase;

class JobFeedTest extends TestCase
{
    use MakesJobPostings;
    use RefreshDatabase;

    public function test_job_feed_renders_active_jobs_matching_the_search(): void
    {
        $user = User::factory()->create();
        $this->makeJob(['title' => 'Senior Laravel Engineer'], $user);
        $this->makeJob(['title' => 'Data Analyst'], $user);
        $this->makeJob(['title' => 'Retired Laravel Role', 'is_active' => false], $user);
        $this->makeJob(['title' => 'Other User Laravel Role']); // unmatched → hidden

        $this->actingAs($user)
            ->get('/jobs?search=laravel')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Jobs/Index')
                ->has('jobs.data', 1)
                ->where('jobs.data.0.title', 'Senior Laravel Engineer')
                ->where('filters.search', 'laravel')
            );
    }

    public function test_hide_dismissed_defaults_on_and_can_be_turned_off(): void
    {
        $user = User::factory()->create();
        $dismissed = $this->makeJob(['title' => 'Dismissed role'], $user);
        $this->makeJob(['title' => 'Open role'], $user);

        JobApplication::create([
            'user_id' => $user->id,
            'job_posting_id' => $dismissed->id,
            'status' => 'dismissed',
        ]);

        $this->actingAs($user)->get('/jobs')
            ->assertInertia(fn (Assert $page) => $page->has('jobs.data', 1)->where('jobs.data.0.title', 'Open role'));

        $this->actingAs($user)->get('/jobs?hide_dismissed=0')
            ->assertInertia(fn (Assert $page) => $page->has('jobs.data', 2));
    }

    public function test_selected_job_opens_the_detail_drawer_with_description(): void
    {
        $user = User::factory()->create();
        $job = $this->makeJob(['title' => 'Platform Engineer', 'description' => 'Own the deploy pipeline.'], $user);

        $this->actingAs($user)->get('/jobs?job='.$job->id)
            ->assertInertia(fn (Assert $page) => $page
                ->where('selectedJob.id', $job->id)
                ->where('selectedJob.description', 'Own the deploy pipeline.')
            );
    }

    public function test_status_button_saves_then_clears_the_same_status(): void
    {
        $user = User::factory()->create();
        $job = $this->makeJob();

        $this->actingAs($user)->post("/jobs/{$job->id}/status", ['status' => 'saved'])->assertRedirect();
        $this->assertDatabaseHas('job_applications', [
            'user_id' => $user->id,
            'job_posting_id' => $job->id,
            'status' => 'saved',
        ]);

        $this->actingAs($user)->post("/jobs/{$job->id}/status", ['status' => 'saved'])->assertRedirect();
        $this->assertDatabaseMissing('job_applications', [
            'user_id' => $user->id,
            'job_posting_id' => $job->id,
        ]);
    }

    public function test_marking_applied_records_the_applied_timestamp(): void
    {
        $user = User::factory()->create();
        $job = $this->makeJob();

        $this->actingAs($user)->post("/jobs/{$job->id}/status", ['status' => 'applied']);

        $application = JobApplication::where('user_id', $user->id)->where('job_posting_id', $job->id)->firstOrFail();
        $this->assertSame('applied', $application->status);
        $this->assertNotNull($application->applied_at);
    }

    public function test_invalid_status_is_rejected(): void
    {
        $user = User::factory()->create();
        $job = $this->makeJob();

        $this->actingAs($user)
            ->post("/jobs/{$job->id}/status", ['status' => 'not-a-status'])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseCount('job_applications', 0);
    }

    public function test_scraper_filters_redirect_alias_goes_to_settings(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/scraper-filters')
            ->assertRedirect('/settings');
    }
}
