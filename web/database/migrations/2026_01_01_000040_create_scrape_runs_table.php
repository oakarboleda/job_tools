<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scrape_runs', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32)->index();
            $table->string('target', 120)->index();
            $table->string('status', 32)->default('queued')->index();
            $table->string('triggered_by', 32)->default('manual');
            $table->unsignedInteger('items_scanned')->default(0);
            $table->unsignedInteger('jobs_found')->default(0);
            $table->unsignedInteger('jobs_created')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->longText('output_log')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scrape_runs');
    }
};
