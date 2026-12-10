<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scraper_settings', function (Blueprint $table) {
            $table->json('title_include_keywords')->nullable()->after('search_keywords');
            $table->json('title_exclude_keywords')->nullable()->after('title_include_keywords');
        });

        $includeDefaults = json_encode([
            'software engineer',
            'full stack engineer',
            'backend engineer',
            'frontend engineer',
            'platform engineer',
            'swe',
            'sde',
        ]);
        $excludeDefaults = json_encode([
            'intern',
            'internship',
            'qa',
            'quality assurance',
            'test engineer',
            'sales engineer',
            'solutions engineer',
            'customer',
            'support',
            'recruiter',
            'manager',
            'director',
            'vp',
        ]);

        DB::table('scraper_settings')
            ->whereNull('title_include_keywords')
            ->update(['title_include_keywords' => $includeDefaults]);

        DB::table('scraper_settings')
            ->whereNull('title_exclude_keywords')
            ->update(['title_exclude_keywords' => $excludeDefaults]);
    }

    public function down(): void
    {
        Schema::table('scraper_settings', function (Blueprint $table) {
            $table->dropColumn(['title_include_keywords', 'title_exclude_keywords']);
        });
    }
};
