<?php

namespace Tests\Feature;

use App\Models\JobApplication;
use App\Models\ScraperSetting;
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
        $this->makeJob(['title' => 'Senior Laravel Engineer']);
        $this->makeJob(['title' => 'Data Analyst']);
        $this->makeJob(['title' => 'Retired Laravel Role', 'is_active' => false]);

        $this->actingAs($user)
            ->get('/jobs?search=laravel')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Jobs/Index')
                ->has('jobs.data', 1)
                ->where('jobs.data.0.title', 'Senior Laravel Engineer')
                ->where('filters.keywords', ['laravel'])
            );
    }

    public function test_empty_job_feed_hydrates_scrape_filters_from_settings(): void
    {
        $user = User::factory()->create();
        ScraperSetting::current()->update([
            'search_keywords' => ['platform engineer'],
            'remote_only' => true,
            'max_post_age_days' => 1,
            'enabled_sources' => ['ats_direct'],
        ]);

        $this->makeJob(['title' => 'Platform Engineer']);
        $this->makeJob(['title' => 'Data Analyst']);

        $this->actingAs($user)
            ->get('/jobs')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.keywords', ['platform engineer'])
                ->where('filters.work_arrangement', 'remote')
                ->where('filters.recency', '24h')
                ->where('filters.sources', ['ats_direct'])
                ->has('jobs.data', 1)
                ->where('jobs.data.0.title', 'Platform Engineer')
            );
    }

    public function test_saving_scrape_filters_updates_scraper_settings(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/jobs/scrape-filters', [
                'keywords' => ['backend engineer', 'staff engineer'],
                'work_arrangement' => 'remote',
                'recency' => '7d',
                'enabled_sources' => ['dailyremote', 'ats_direct'],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $settings = ScraperSetting::current()->fresh();
        $this->assertSame(['backend engineer', 'staff engineer'], $settings->search_keywords);
        $this->assertTrue($settings->remote_only);
        $this->assertSame(7, $settings->max_post_age_days);
        $this->assertSame(['dailyremote', 'ats_direct'], $settings->enabled_sources);
        $this->assertContains('backend engineer', $settings->toPythonConfig()['search_keywords']);
    }

    public function test_hide_dismissed_defaults_on_and_can_be_turned_off(): void
    {
        $user = User::factory()->create();
        ScraperSetting::current()->update([
            'search_keywords' => ['software engineer'],
            'remote_only' => false,
            'max_post_age_days' => 14,
            'enabled_sources' => ['ats_direct'],
        ]);

        $dismissed = $this->makeJob(['title' => 'Dismissed Software Engineer']);
        $this->makeJob(['title' => 'Open Software Engineer']);

        JobApplication::create([
            'user_id' => $user->id,
            'job_posting_id' => $dismissed->id,
            'status' => 'dismissed',
        ]);

        $this->actingAs($user)->get('/jobs?keywords[]=software%20engineer&work_arrangement=&recency=all&sources[]=ats_direct')
            ->assertInertia(fn (Assert $page) => $page->has('jobs.data', 1)->where('jobs.data.0.title', 'Open Software Engineer'));

        $this->actingAs($user)->get('/jobs?keywords[]=software%20engineer&work_arrangement=&recency=all&sources[]=ats_direct&hide_dismissed=0')
            ->assertInertia(fn (Assert $page) => $page->has('jobs.data', 2));
    }

    public function test_selected_job_opens_the_detail_drawer_with_description(): void
    {
        $user = User::factory()->create();
        $job = $this->makeJob(['title' => 'Platform Engineer', 'description' => 'Own the deploy pipeline.']);

        $this->actingAs($user)->get('/jobs?job='.$job->id.'&keywords[]=Platform%20Engineer&work_arrangement=&recency=all&sources[]=ats_direct')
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
}
