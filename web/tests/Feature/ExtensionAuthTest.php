<?php

namespace Tests\Feature;

use App\Http\Controllers\ExtensionConnectController;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExtensionAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_me_returns_laravel_user_without_google_tokens(): void
    {
        $user = User::factory()->create([
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.email', 'ada@example.com')
            ->assertJsonPath('google_connected', false)
            ->assertJsonMissingPath('user.password')
            ->assertJsonMissingPath('access_token')
            ->assertJsonMissingPath('refresh_token');
    }

    public function test_connect_issues_token_for_authenticated_user_and_redirects(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com']);
        $redirect = 'https://abcdefghijklmnopabcdefghijklmnop.chromiumapp.org/';

        $response = $this->actingAs($user)->post('/extension/connect', [
            'redirect_uri' => $redirect,
        ]);

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertNotNull($location);
        $this->assertStringStartsWith($redirect.'#', $location);
        $this->assertStringContainsString('access_token=', $location);
        $this->assertStringContainsString('user_id='.$user->id, $location);

        $inertia = $this->actingAs($user)->post('/extension/connect', [
            'redirect_uri' => $redirect,
        ], [
            'X-Inertia' => 'true',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $inertia->assertStatus(409);
        $inertiaLocation = $inertia->headers->get('X-Inertia-Location');
        $this->assertNotNull($inertiaLocation);
        $this->assertStringStartsWith($redirect.'#', $inertiaLocation);
        $this->assertStringContainsString('access_token=', $inertiaLocation);

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'chrome-extension',
        ]);
    }

    public function test_connect_revokes_prior_chrome_extension_tokens_on_reauth(): void
    {
        $user = User::factory()->create();
        $old = $user->createToken('chrome-extension', ['extension']);
        $redirect = 'https://abcdefghijklmnopabcdefghijklmnop.chromiumapp.org/';

        $this->actingAs($user)->post('/extension/connect', [
            'redirect_uri' => $redirect,
        ])->assertRedirect();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $old->accessToken->id,
        ]);
        $this->assertSame(1, $user->tokens()->where('name', 'chrome-extension')->count());
    }

    public function test_connect_rejects_arbitrary_redirect_hosts(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/extension/connect')
            ->post('/extension/connect', [
                'redirect_uri' => 'https://evil.example/steal',
            ])
            ->assertSessionHasErrors('redirect_uri');
    }

    public function test_chromiumapp_redirect_uri_allowlist(): void
    {
        $controller = app(ExtensionConnectController::class);

        $this->assertTrue(
            $controller->isAllowedRedirectUri('https://abcdefghijklmnopabcdefghijklmnop.chromiumapp.org/')
        );
        $this->assertTrue(
            $controller->isAllowedRedirectUri('https://abcdefghijklmnopabcdefghijklmnop.chromiumapp.org')
        );
        $this->assertFalse(
            $controller->isAllowedRedirectUri('https://evil.example/')
        );
        $this->assertFalse(
            $controller->isAllowedRedirectUri('http://abcdefghijklmnopabcdefghijklmnop.chromiumapp.org/')
        );
        $this->assertFalse(
            $controller->isAllowedRedirectUri('https://abcdefghijklmnopqrstuvwxyzabcdef.chromiumapp.org/')
        );
    }

    public function test_sanctum_token_scopes_api_to_owning_user(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $posting = JobPosting::query()->create([
            'source' => 'Test',
            'title' => 'Engineer',
            'company' => 'Acme',
            'url' => 'https://example.com/jobs/auth-1',
            'url_hash' => JobPosting::hashUrl('https://example.com/jobs/auth-1'),
            'first_seen_at' => now(),
            'last_seen_at' => now(),
            'is_active' => true,
        ]);

        $application = JobApplication::query()->create([
            'user_id' => $owner->id,
            'job_posting_id' => $posting->id,
            'status' => 'saved',
        ]);

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/applications/'.$application->id)
            ->assertOk()
            ->assertJsonPath('application.id', $application->id);

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/applications/'.$application->id)->assertForbidden();
    }

    public function test_guest_is_redirected_to_login_for_extension_connect(): void
    {
        $this->get('/extension/connect?redirect_uri='.urlencode('https://abcdefghijklmnopabcdefghijklmnop.chromiumapp.org/'))
            ->assertRedirect(route('login'));
    }
}
