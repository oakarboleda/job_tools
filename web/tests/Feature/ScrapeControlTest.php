<?php

namespace Tests\Feature;

use App\Jobs\RunAtsCheckJob;
use App\Jobs\RunAtsDiscoveryJob;
use App\Jobs\RunSourceScrapeJob;
use App\Models\AtsBoard;
use App\Models\ScrapeRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ScrapeControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_boards_page_lists_boards_with_provider_summary(): void
    {
        $user = User::factory()->create();
        AtsBoard::create(['ats' => 'ashby', 'slug' => 'stripe', 'board_url' => 'https://jobs.ashbyhq.com/stripe', 'api_url' => 'https://example.com/api', 'open_jobs' => 3, 'is_active' => true]);
        AtsBoard::create(['ats' => 'ashby', 'slug' => 'muted-co', 'board_url' => 'https://jobs.ashbyhq.com/muted-co', 'api_url' => 'https://example.com/api2', 'open_jobs' => 0, 'is_active' => false]);

        $this->actingAs($user)->get('/boards?active_filter=inactive')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Boards/Index')
                ->has('boards.data', 1)
                ->where('boards.data.0.slug', 'muted-co')
                ->where('summary.ashby.total_boards', 2)
                ->where('summary.ashby.active_boards', 1)
                ->where('canInitiateScrapes', false)
            );
    }

    public function test_muting_a_board_toggles_its_active_flag(): void
    {
        $user = User::factory()->admin()->create();
        $board = AtsBoard::create(['ats' => 'ashby', 'slug' => 'stripe', 'api_url' => 'https://example.com/api', 'is_active' => true]);

        $this->actingAs($user)->patch("/boards/{$board->id}/toggle")->assertRedirect();
        $this->assertFalse($board->fresh()->is_active);

        $this->actingAs($user)->patch("/boards/{$board->id}/toggle")->assertRedirect();
        $this->assertTrue($board->fresh()->is_active);
    }

    public function test_non_admin_cannot_mute_boards(): void
    {
        $user = User::factory()->create();
        $board = AtsBoard::create(['ats' => 'ashby', 'slug' => 'stripe', 'api_url' => 'https://example.com/api', 'is_active' => true]);

        $this->actingAs($user)->patch("/boards/{$board->id}/toggle")->assertForbidden();
        $this->assertTrue($board->fresh()->is_active);
    }

    public function test_checking_one_board_queues_an_ats_run_for_that_board(): void
    {
        Queue::fake();
        $user = User::factory()->admin()->create();
        $board = AtsBoard::create(['ats' => 'ashby', 'slug' => 'stripe', 'api_url' => 'https://example.com/api', 'is_active' => true]);

        $this->actingAs($user)->post("/boards/{$board->id}/check")->assertRedirect();

        Queue::assertPushed(RunAtsCheckJob::class);
        $this->assertDatabaseHas('scrape_runs', [
            'type' => ScrapeRun::TYPE_CHECK_ATS,
            'target' => 'ashby',
            'user_id' => $user->id,
        ]);
    }

    public function test_non_admin_cannot_check_a_board(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $board = AtsBoard::create(['ats' => 'ashby', 'slug' => 'stripe', 'api_url' => 'https://example.com/api', 'is_active' => true]);

        $this->actingAs($user)->post("/boards/{$board->id}/check")->assertForbidden();
        Queue::assertNothingPushed();
    }

    public function test_unknown_provider_check_returns_404(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->post('/boards/providers/not-real/check')->assertNotFound();
    }

    public function test_scrape_monitor_is_admin_only(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/runs')->assertForbidden();
    }

    public function test_scrape_monitor_renders_runs_and_selected_log(): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->create();
        $run = ScrapeRun::create([
            'user_id' => $admin->id,
            'type' => ScrapeRun::TYPE_CHECK_ATS,
            'target' => 'ashby',
            'status' => ScrapeRun::STATUS_COMPLETED,
            'triggered_by' => 'manual',
            'output_log' => 'checked 4 boards',
        ]);
        ScrapeRun::create([
            'user_id' => $other->id,
            'type' => ScrapeRun::TYPE_CHECK_ATS,
            'target' => 'lever',
            'status' => ScrapeRun::STATUS_COMPLETED,
            'triggered_by' => 'schedule',
            'output_log' => 'other user run',
        ]);

        $this->actingAs($admin)->get("/runs?run={$run->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('Runs/Index')
                ->has('runs', 1)
                ->where('selectedRun.id', $run->id)
                ->where('selectedRun.output_log', 'checked 4 boards')
                ->where('canInitiateScrapes', true)
            );
    }

    public function test_ats_check_run_is_queued_for_a_valid_provider(): void
    {
        Queue::fake();
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->post('/runs/ats-check', ['ats' => 'ashby', 'limit' => 50, 'all_ages' => true])
            ->assertRedirect()
            ->assertSessionHas('success');

        Queue::assertPushed(RunAtsCheckJob::class);
    }

    public function test_ats_check_all_queues_every_provider(): void
    {
        Queue::fake();
        $user = User::factory()->admin()->create();
        $providers = array_keys(config('scraper.ats_providers'));

        $this->actingAs($user)
            ->post('/runs/ats-check', ['ats' => 'all'])
            ->assertRedirect()
            ->assertSessionHas('success');

        Queue::assertPushed(RunAtsCheckJob::class, count($providers));
    }

    public function test_non_admin_cannot_queue_ats_check(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/runs/ats-check', ['ats' => 'ashby'])
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_ats_check_rejects_an_unknown_provider(): void
    {
        Queue::fake();
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->post('/runs/ats-check', ['ats' => 'bogus'])
            ->assertSessionHasErrors('ats');

        Queue::assertNothingPushed();
    }

    public function test_discovery_run_is_queued_for_a_valid_provider(): void
    {
        Queue::fake();
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->post('/runs/ats-discovery', ['ats' => 'lever', 'max_pages' => 5])
            ->assertRedirect();

        Queue::assertPushed(RunAtsDiscoveryJob::class);
    }

    public function test_discovery_all_queues_discoverable_providers(): void
    {
        Queue::fake();
        $user = User::factory()->admin()->create();
        $discoverable = array_values(array_diff(
            array_keys(config('scraper.ats_providers')),
            config('scraper.manual_providers', []),
        ));

        $this->actingAs($user)
            ->post('/runs/ats-discovery', ['ats' => 'all'])
            ->assertRedirect();

        Queue::assertPushed(RunAtsDiscoveryJob::class, count($discoverable));
    }

    public function test_non_admin_cannot_queue_discovery(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/runs/ats-discovery', ['ats' => 'lever', 'max_pages' => 5])
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_source_scrape_is_queued_for_a_known_source(): void
    {
        Queue::fake();
        $user = User::factory()->admin()->create();
        $source = array_key_first(config('scraper.sources'));

        $this->actingAs($user)
            ->post('/runs/source', ['source' => $source])
            ->assertRedirect();

        Queue::assertPushed(RunSourceScrapeJob::class);
    }

    public function test_source_scrape_all_queues_every_source(): void
    {
        Queue::fake();
        $user = User::factory()->admin()->create();
        $sources = array_keys(config('scraper.sources'));

        $this->actingAs($user)
            ->post('/runs/source', ['source' => 'all'])
            ->assertRedirect();

        Queue::assertPushed(RunSourceScrapeJob::class, count($sources));
    }

    public function test_non_admin_cannot_queue_source_scrape(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $source = array_key_first(config('scraper.sources'));

        $this->actingAs($user)
            ->post('/runs/source', ['source' => $source])
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_browser_source_scrape_defaults_to_headed_mode(): void
    {
        Queue::fake();
        $user = User::factory()->admin()->create();
        $browserSource = collect(config('scraper.sources'))
            ->filter(fn (array $meta) => ($meta['requires_browser'] ?? false) === true)
            ->keys()
            ->first();

        $this->assertNotNull($browserSource);

        $this->actingAs($user)
            ->post('/runs/source', ['source' => $browserSource])
            ->assertRedirect()
            ->assertSessionHas('success');

        Queue::assertPushed(RunSourceScrapeJob::class, function (RunSourceScrapeJob $job) use ($browserSource) {
            return $job->source === $browserSource && $job->headed === true;
        });
    }

    public function test_browser_source_scrape_can_run_headless(): void
    {
        Queue::fake();
        $user = User::factory()->admin()->create();
        $browserSource = collect(config('scraper.sources'))
            ->filter(fn (array $meta) => ($meta['requires_browser'] ?? false) === true)
            ->keys()
            ->first();

        $this->assertNotNull($browserSource);

        $this->actingAs($user)
            ->post('/runs/source', ['source' => $browserSource, 'headed' => false])
            ->assertRedirect();

        Queue::assertPushed(RunSourceScrapeJob::class, function (RunSourceScrapeJob $job) use ($browserSource) {
            return $job->source === $browserSource && $job->headed === false;
        });
    }

    public function test_source_scrape_rejects_an_unknown_source(): void
    {
        Queue::fake();
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->post('/runs/source', ['source' => 'not-a-source'])
            ->assertSessionHasErrors('source');

        Queue::assertNothingPushed();
    }
}
