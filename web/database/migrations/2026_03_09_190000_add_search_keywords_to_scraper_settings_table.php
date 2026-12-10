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
            $table->json('search_keywords')->nullable()->after('title_exclude_regex');
        });

        $defaults = json_encode([
            'software engineer',
            'full stack engineer',
            'backend engineer',
            'frontend engineer',
            'platform engineer',
        ]);

        DB::table('scraper_settings')
            ->whereNull('search_keywords')
            ->update(['search_keywords' => $defaults]);
    }

    public function down(): void
    {
        Schema::table('scraper_settings', function (Blueprint $table) {
            $table->dropColumn('search_keywords');
        });
    }
};
