<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scraper_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('remote_only')->default(true);
            $table->boolean('usa_only')->default(true);
            $table->unsignedInteger('max_post_age_days')->default(3);
            $table->unsignedInteger('max_workers')->default(20);
            $table->text('title_include_regex')->nullable();
            $table->text('title_exclude_regex')->nullable();
            $table->json('enabled_sources')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scraper_settings');
    }
};
