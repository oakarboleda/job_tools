<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            $table->string('interest', 32)->nullable()->after('status');
            $table->string('industry', 255)->nullable()->after('interest');
            $table->longText('required_qualifications')->nullable()->after('notes');
            $table->longText('preferred_qualifications')->nullable()->after('required_qualifications');
            $table->longText('job_description_snapshot')->nullable()->after('preferred_qualifications');
            $table->string('resume_version', 64)->nullable()->after('job_description_snapshot');
            $table->text('resume_url')->nullable()->after('resume_version');
            $table->text('cover_letter_url')->nullable()->after('resume_url');
            $table->string('local_id', 64)->nullable()->after('cover_letter_url');
            $table->unique(['user_id', 'local_id']);
        });
    }

    public function down(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'local_id']);
            $table->dropColumn([
                'interest',
                'industry',
                'required_qualifications',
                'preferred_qualifications',
                'job_description_snapshot',
                'resume_version',
                'resume_url',
                'cover_letter_url',
                'local_id',
            ]);
        });
    }
};
