<?php

namespace Tests\Feature;

use App\Jobs\RunAtsCheckJob;
use App\Models\AtsBoard;
use App\Models\ScrapeRun;
use App\Models\ScraperSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FilterSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function validPayload(array $overrides = []): array
    {
        $source = array_key_first(config('scraper.sources'));

        return array_merge([
            'location_code' => 'CA',
            'work_arrangements' => ['Remote', 'Hybrid'],
            'max_post_age_days' => 14,
            'max_workers' => 8,
            'search_keywords' => ['software engineer', 'platform engineer'],
            'title_include_keywords' => ['software engineer', 'swe'],
            'title_exclude_keywords' => ['intern', 'manager'],
            'enabled_sources' => [$source],
        ], $overrides);
    }

    public function test_settings_page_renders_current_filters_and_source_groups(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/settings')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Index')
                ->has('settings')
                ->has('defaults.title_include_keywords')
                ->has('defaults.title_exclude_keywords')
                ->has('groups.api')
                ->has('states.CA')
                ->has('workArrangementOptions')
                ->where('canStartFirstAtsScrape', true)
                ->where('firstScrapeProgress', null)
            );
    }

    public function test_regular_user_can_start_one_first_ats_scrape(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        AtsBoard::create([
            'ats' => 'ashby',
            'slug' => 'stripe',
            'api_url' => 'https://example.com/api',
            'is_active' => true,
        ]);
        AtsBoard::create([
            'ats' => 'greenhouse',
            'slug' => 'acme',
            'api_url' => 'https://example.com/api2',
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->post('/settings/first-scrape', $this->validPayload())
            ->assertRedirect(route('settings.index'))
            ->assertSessionHas('success');

        $settings = ScraperSetting::forUser($user)->fresh();
        $this->assertSame(['software engineer', 'platform engineer'], $settings->search_keywords);

        Queue::assertPushed(RunAtsCheckJob::class, 2);
        $this->assertSame(2, ScrapeRun::query()
            ->where('user_id', $user->id)
            ->where('type', ScrapeRun::TYPE_CHECK_ATS)
            ->where('triggered_by', 'first_scrape')
            ->count());

        $this->assertFalse($user->fresh()->canStartFirstAtsScrape());

        $this->actingAs($user)
            ->post('/settings/first-scrape', $this->validPayload())
            ->assertForbidden();
    }

    public function test_admin_cannot_use_first_scrape_endpoint(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post('/settings/first-scrape', $this->validPayload())
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_settings_page_exposes_first_scrape_progress(): void
    {
        $user = User::factory()->create();
        ScrapeRun::create([
            'user_id' => $user->id,
            'type' => ScrapeRun::TYPE_CHECK_ATS,
            'target' => 'ashby',
            'status' => ScrapeRun::STATUS_COMPLETED,
            'triggered_by' => 'first_scrape',
            'jobs_found' => 4,
        ]);
        ScrapeRun::create([
            'user_id' => $user->id,
            'type' => ScrapeRun::TYPE_CHECK_ATS,
            'target' => 'greenhouse',
            'status' => ScrapeRun::STATUS_RUNNING,
            'triggered_by' => 'first_scrape',
            'jobs_found' => 1,
        ]);

        $this->actingAs($user)->get('/settings')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Index')
                ->where('canStartFirstAtsScrape', false)
                ->where('firstScrapeProgress.total', 2)
                ->where('firstScrapeProgress.completed', 1)
                ->where('firstScrapeProgress.running', 1)
                ->where('firstScrapeProgress.percent', 50)
                ->where('firstScrapeProgress.done', false)
                ->where('firstScrapeProgress.jobs_found', 5)
            );
    }

    public function test_valid_settings_are_saved(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/settings', $this->validPayload())
            ->assertRedirect()
            ->assertSessionHas('success', 'Scraper filter saved. Upcoming scrape runs will use these rules.');

        $settings = ScraperSetting::forUser($user)->fresh();
        $this->assertTrue($settings->usa_only);
        $this->assertSame('CA', $settings->preferred_state);
        $this->assertSame(['Remote', 'Hybrid'], $settings->work_arrangements);
        $this->assertFalse($settings->remote_only);
        $this->assertSame(14, $settings->max_post_age_days);
        $this->assertSame(8, $settings->max_workers);
        $this->assertSame(['software engineer', 'platform engineer'], $settings->search_keywords);
        $this->assertSame(['software engineer', 'swe'], $settings->title_include_keywords);
        $this->assertSame(['intern', 'manager'], $settings->title_exclude_keywords);
        $this->assertSame(['software engineer', 'swe'], $settings->toPythonConfig()['title_include_keywords']);
        $this->assertStringContainsString('software engineer', $settings->toPythonConfig()['title_include_regex']);
        $this->assertSame('CA', $settings->toPythonConfig()['location_code']);
    }

    public function test_empty_keyword_lists_are_allowed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/settings', $this->validPayload([
                'search_keywords' => [],
                'title_include_keywords' => ['engineering manager'],
                'title_exclude_keywords' => [],
            ]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $settings = ScraperSetting::forUser($user)->fresh();
        $this->assertSame([], $settings->search_keywords);
        $this->assertSame(['engineering manager'], $settings->title_include_keywords);
        $this->assertSame([], $settings->title_exclude_keywords);
        $this->assertSame('engineering manager', $settings->toPythonConfig()['title_include_regex']);
        $this->assertSame('(?!)', $settings->toPythonConfig()['title_exclude_regex']);
    }

    public function test_out_of_range_numbers_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/settings', $this->validPayload(['max_post_age_days' => 0, 'max_workers' => 500]))
            ->assertSessionHasErrors(['max_post_age_days', 'max_workers']);
    }

    public function test_unknown_sources_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/settings', $this->validPayload(['enabled_sources' => ['made-up-source']]))
            ->assertSessionHasErrors('enabled_sources.0');
    }

    public function test_work_arrangements_require_at_least_one_option(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/settings', $this->validPayload(['work_arrangements' => []]))
            ->assertSessionHasErrors('work_arrangements');
    }
}
