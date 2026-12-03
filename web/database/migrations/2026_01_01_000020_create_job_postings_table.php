<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_postings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ats_board_id')->nullable()->constrained('ats_boards')->nullOnDelete();
            $table->string('source', 120)->index();
            $table->string('ats', 64)->nullable()->index();
            $table->string('external_id', 255)->nullable();
            $table->string('title', 500);
            $table->string('company', 255)->index();
            $table->text('url');
            $table->char('url_hash', 64)->unique();
            $table->string('apply_domain', 255)->nullable();
            $table->string('location', 500)->nullable();
            $table->string('work_arrangement', 64)->nullable()->index();
            $table->string('seniority', 120)->nullable();
            $table->string('employment_type', 120)->nullable();
            $table->timestamp('posted_at')->nullable()->index();
            $table->string('compensation', 255)->nullable();
            $table->string('ghost_score', 64)->nullable();
            $table->text('tags')->nullable();
            $table->longText('description')->nullable();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_postings');
    }
};
