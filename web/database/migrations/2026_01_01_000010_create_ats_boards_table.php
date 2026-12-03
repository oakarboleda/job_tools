<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ats_boards', function (Blueprint $table) {
            $table->id();
            $table->string('ats', 64)->index();
            $table->string('slug', 255);
            $table->string('board_url', 1024)->nullable();
            $table->string('api_url', 1024)->nullable();
            $table->unsignedInteger('open_jobs')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('last_discovered_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();

            $table->unique(['ats', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ats_boards');
    }
};
