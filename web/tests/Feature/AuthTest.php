<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_can_log_in_and_land_on_the_job_feed(): void
    {
        $user = User::factory()->create([
            'email' => 'demo@example.com',
            'password' => Hash::make('password'),
        ]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/jobs');

        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_credentials_return_an_inertia_error_on_the_email_field(): void
    {
        User::factory()->create(['email' => 'demo@example.com', 'password' => Hash::make('password')]);

        $this->from('/login')
            ->post('/login', ['email' => 'demo@example.com', 'password' => 'wrong'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_guests_cannot_reach_the_job_feed(): void
    {
        $this->get('/jobs')->assertRedirect('/login');
    }

    public function test_users_can_register_and_are_logged_in(): void
    {
        $this->post('/register', [
            'name' => 'Job Seeker',
            'email' => 'new@example.com',
            'password' => 'a-very-long-password-123',
            'password_confirmation' => 'a-very-long-password-123',
        ])->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'new@example.com']);
        $this->assertAuthenticated();
    }

    public function test_register_page_renders_the_react_component(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Register'));
    }

    public function test_logout_ends_the_session(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/logout')->assertRedirect();

        $this->assertGuest();
    }
}
