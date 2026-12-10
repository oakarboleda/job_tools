<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HorizonAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_horizon_and_sees_nav_permission(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin@example.com',
        ]);

        $this->assertTrue(Gate::forUser($admin)->allows('viewHorizon'));

        $this->actingAs($admin)
            ->get('/jobs')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.is_admin', true)
                ->where('auth.can.viewHorizon', true)
                ->etc());
    }

    public function test_test_user_cannot_view_horizon_or_see_nav_permission(): void
    {
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'is_admin' => false,
        ]);

        $this->assertTrue(Gate::forUser($user)->denies('viewHorizon'));

        $this->actingAs($user)
            ->get('/jobs')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.is_admin', false)
                ->where('auth.can.viewHorizon', false)
                ->etc());

        $this->actingAs($user)
            ->get('/horizon')
            ->assertForbidden();
    }
}
