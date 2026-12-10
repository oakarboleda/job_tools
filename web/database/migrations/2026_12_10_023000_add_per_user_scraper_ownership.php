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
            $table->foreignId('user_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });

        Schema::table('scrape_runs', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->index('user_id');
        });

        Schema::create('user_job_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_posting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scrape_run_id')->nullable()->constrained('scrape_runs')->nullOnDelete();
            $table->timestamp('first_matched_at')->nullable();
            $table->timestamp('last_matched_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'job_posting_id']);
            $table->index(['user_id', 'last_matched_at']);
        });

        $ownerId = DB::table('users')->where('is_admin', true)->orderBy('id')->value('id')
            ?? DB::table('users')->orderBy('id')->value('id');

        if ($ownerId !== null) {
            $legacySettings = DB::table('scraper_settings')->whereNull('user_id')->orderBy('id')->first();
            if ($legacySettings) {
                DB::table('scraper_settings')->where('id', $legacySettings->id)->update(['user_id' => $ownerId]);
            }

            $userIds = DB::table('users')->pluck('id');
            $template = DB::table('scraper_settings')->where('user_id', $ownerId)->first();
            foreach ($userIds as $userId) {
                if ((int) $userId === (int) $ownerId) {
                    continue;
                }
                if (DB::table('scraper_settings')->where('user_id', $userId)->exists()) {
                    continue;
                }
                if (! $template) {
                    continue;
                }
                $copy = (array) $template;
                unset($copy['id']);
                $copy['user_id'] = $userId;
                $copy['created_at'] = now();
                $copy['updated_at'] = now();
                DB::table('scraper_settings')->insert($copy);
            }

            $postingIds = DB::table('job_postings')->pluck('id');
            $now = now();
            foreach ($postingIds as $postingId) {
                DB::table('user_job_matches')->insertOrIgnore([
                    'user_id' => $ownerId,
                    'job_posting_id' => $postingId,
                    'scrape_run_id' => null,
                    'first_matched_at' => $now,
                    'last_matched_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Drop leftover global settings rows (should already be assigned).
        DB::table('scraper_settings')->whereNull('user_id')->delete();

        Schema::table('scraper_settings', function (Blueprint $table) {
            $table->unique('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_job_matches');

        Schema::table('scrape_runs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });

        Schema::table('scraper_settings', function (Blueprint $table) {
            $table->dropUnique(['user_id']);
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
