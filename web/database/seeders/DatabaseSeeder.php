<?php

namespace Database\Seeders;

use App\Models\ScraperSetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@example.com'],
            [
                'name' => 'Admin',
                'password' => Hash::make('roswell'),
            ]
        );

        User::query()->firstOrCreate(
            ['email' => 'demo@example.com'],
            [
                'name' => 'Job Seeker',
                'password' => Hash::make('password'),
            ]
        );

        ScraperSetting::current();
    }
}
