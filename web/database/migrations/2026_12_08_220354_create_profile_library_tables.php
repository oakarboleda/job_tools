<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_job_titles', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->index('user_id');
            $table->text('job_title');
            $table->text('approved');
            $table->text('evidence');
            $table->text('review_notes');
            $table->timestamps();
        });

        Schema::create('profile_keywords', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->index('user_id');
            $table->text('primary_keyword');
            $table->text('alternate_terminology');
            $table->text('category');
            $table->text('status');
            $table->text('source');
            $table->timestamps();
        });

        Schema::create('profile_skills', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->index('user_id');
            $table->text('skill');
            $table->text('category');
            $table->text('last_used');
            $table->text('verified');
            $table->text('source');
            $table->text('review_notes');
            $table->timestamps();
        });

        Schema::create('profile_employments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->index('user_id');
            $table->text('company');
            $table->text('original_title');
            $table->text('start');
            $table->text('end');
            $table->text('location');
            $table->text('employment_type');
            $table->text('source');
            $table->text('status');
            $table->text('documentation');
            $table->text('review_notes');
            $table->timestamps();
        });

        Schema::create('profile_bullets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->index('user_id');
            $table->foreignUlid('employment_id')->constrained('profile_employments')->cascadeOnDelete();
            $table->index('employment_id');
            $table->text('existing_bullet');
            $table->text('status');
            $table->text('metrics_outcomes');
            $table->text('source');
            $table->text('source_location');
            $table->text('documentation');
            $table->text('review_notes');
            $table->timestamps();
        });

        Schema::create('profile_bullet_keywords', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->index('user_id');
            $table->foreignUlid('bullet_id')->constrained('profile_bullets')->cascadeOnDelete();
            $table->index('bullet_id');
            $table->foreignUlid('keyword_id')->constrained('profile_keywords')->cascadeOnDelete();
            $table->index('keyword_id');
            $table->text('mapping_status');
            $table->text('source');
            $table->unique(['bullet_id', 'keyword_id']);
            $table->timestamps();
        });

        Schema::create('profile_summaries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->index('user_id');
            $table->text('summary');
            $table->text('focus');
            $table->text('status');
            $table->text('source');
            $table->text('review_notes');
            $table->timestamps();
        });

        Schema::create('profile_resume_imports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('original_filename');
            $table->string('mime');
            $table->string('storage_path');
            $table->string('extracted_text_hash', 64)->nullable();
            $table->string('status');
            $table->text('error')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_resume_imports');
        Schema::dropIfExists('profile_summaries');
        Schema::dropIfExists('profile_bullet_keywords');
        Schema::dropIfExists('profile_bullets');
        Schema::dropIfExists('profile_employments');
        Schema::dropIfExists('profile_skills');
        Schema::dropIfExists('profile_keywords');
        Schema::dropIfExists('profile_job_titles');
    }
};
