<?php

namespace Database\Seeders;

use App\Models\ScraperSetting;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Pass plain passwords — User's `hashed` cast hashes them once.
        User::query()->updateOrCreate(
            ['email' => 'admin@example.com'],
            [
                'name' => 'Admin',
                'password' => 'roswell',
                'is_admin' => true,
            ]
        );

        User::query()->updateOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test User',
                'password' => 'roswell',
                'is_admin' => false,
            ]
        );

        User::query()->updateOrCreate(
            ['email' => 'demo@example.com'],
            [
                'name' => 'Job Seeker',
                'password' => 'roswell',
                'is_admin' => false,
            ]
        );

        $this->call(EngineeringManagerExampleSeeder::class);

        foreach (User::query()->orderBy('id')->get() as $user) {
            ScraperSetting::forUser($user);
        }
    }
}
