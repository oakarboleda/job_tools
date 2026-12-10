<?php

namespace Tests\Feature;

use App\Models\ScraperSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FilterSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function validPayload(array $overrides = []): array
    {
        $source = array_key_first(config('scraper.sources'));

        return array_merge([
            'remote_only' => true,
            'usa_only' => false,
            'max_post_age_days' => 14,
            'max_workers' => 8,
            'title_include_regex' => 'engineer',
            'title_exclude_regex' => 'intern',
            'search_keywords' => ['software engineer', 'platform engineer'],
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
                ->has('defaults.title_include_regex')
                ->has('groups.api')
            );
    }

    public function test_valid_settings_are_saved(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/settings', $this->validPayload())
            ->assertRedirect()
            ->assertSessionHas('success');

        $settings = ScraperSetting::current()->fresh();
        $this->assertTrue($settings->remote_only);
        $this->assertSame(14, $settings->max_post_age_days);
        $this->assertSame(8, $settings->max_workers);
        $this->assertSame('engineer', $settings->title_include_regex);
        $this->assertSame(['software engineer', 'platform engineer'], $settings->search_keywords);
        $this->assertSame(['software engineer', 'platform engineer'], $settings->toPythonConfig()['search_keywords']);
    }

    public function test_invalid_regex_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/settings', $this->validPayload(['title_include_regex' => '(unclosed']))
            ->assertSessionHasErrors('title_include_regex');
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
}
