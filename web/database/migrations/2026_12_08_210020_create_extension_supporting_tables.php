<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_identity_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('resolved_job_posting_id')->nullable()->constrained('job_postings')->nullOnDelete();
            $table->json('candidate_job_posting_ids')->nullable();
            $table->string('reason', 255);
            $table->json('payload');
            $table->string('status', 32)->default('pending')->index();
            $table->timestamps();
        });

        Schema::create('applicant_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('first_name', 120)->nullable();
            $table->string('last_name', 120)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('phone', 64)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('state', 120)->nullable();
            $table->string('postal_code', 32)->nullable();
            $table->string('country', 120)->nullable();
            $table->string('linkedin', 500)->nullable();
            $table->string('github', 500)->nullable();
            $table->string('website', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('user_google_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('google_user_id', 255)->nullable();
            $table->string('email', 255)->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->json('scopes')->nullable();
            $table->timestamps();
        });

        Schema::create('user_resume_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('spreadsheet_id', 255)->nullable();
            $table->string('spreadsheet_name', 500)->nullable();
            $table->string('template_doc_id', 255)->nullable();
            $table->string('template_doc_name', 500)->nullable();
            $table->string('default_output_folder_id', 255)->nullable();
            $table->string('default_output_folder_name', 500)->nullable();
            $table->string('source_folder_id', 255)->nullable();
            $table->string('source_folder_name', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('resume_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_application_id')->constrained('job_applications')->cascadeOnDelete();
            $table->uuid('generation_id')->unique();
            $table->string('version_label', 64)->nullable();
            $table->string('document_id', 255)->nullable();
            $table->text('document_url')->nullable();
            $table->string('folder_id', 255)->nullable();
            $table->json('approved_snapshot')->nullable();
            $table->string('status', 32)->default('pending')->index();
            $table->boolean('history_logged')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'job_application_id']);
        });

        Schema::create('cover_letter_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_application_id')->nullable()->constrained('job_applications')->nullOnDelete();
            $table->string('drive_file_id', 255)->nullable();
            $table->text('drive_file_url')->nullable();
            $table->string('folder_id', 255)->nullable();
            $table->string('file_name', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('extension_import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 32)->default('previewed');
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->unsignedInteger('needs_review_count')->default(0);
            $table->json('summary')->nullable();
            $table->timestamps();
        });

        Schema::create('extension_import_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('extension_import_batches')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('local_id', 64);
            $table->foreignId('job_application_id')->nullable()->constrained('job_applications')->nullOnDelete();
            $table->foreignId('job_posting_id')->nullable()->constrained('job_postings')->nullOnDelete();
            $table->string('action', 32);
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'local_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extension_import_items');
        Schema::dropIfExists('extension_import_batches');
        Schema::dropIfExists('cover_letter_documents');
        Schema::dropIfExists('resume_documents');
        Schema::dropIfExists('user_resume_settings');
        Schema::dropIfExists('user_google_accounts');
        Schema::dropIfExists('applicant_profiles');
        Schema::dropIfExists('job_identity_reviews');
    }
};
