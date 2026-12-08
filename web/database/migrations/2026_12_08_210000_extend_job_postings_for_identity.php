<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->string('requisition_id', 255)->nullable()->after('external_id');
            $table->string('company_normalized', 255)->nullable()->after('company')->index();
            $table->json('source_urls')->nullable()->after('url');
        });

        Schema::table('job_postings', function (Blueprint $table) {
            $table->index(['ats', 'external_id']);
            $table->index(['ats_board_id', 'external_id']);
            $table->index(['company_normalized', 'requisition_id']);
        });
    }

    public function down(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->dropIndex(['ats', 'external_id']);
            $table->dropIndex(['ats_board_id', 'external_id']);
            $table->dropIndex(['company_normalized', 'requisition_id']);
            $table->dropColumn(['requisition_id', 'company_normalized', 'source_urls']);
        });
    }
};
