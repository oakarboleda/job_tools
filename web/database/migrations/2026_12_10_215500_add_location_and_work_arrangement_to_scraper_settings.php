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
            $table->string('preferred_state', 2)->nullable()->after('usa_only');
            $table->json('work_arrangements')->nullable()->after('preferred_state');
        });

        $rows = DB::table('scraper_settings')->select('id', 'remote_only')->get();
        foreach ($rows as $row) {
            $arrangements = $row->remote_only
                ? json_encode(['Remote'])
                : json_encode(['Remote', 'Hybrid', 'On-site']);

            DB::table('scraper_settings')->where('id', $row->id)->update([
                'work_arrangements' => $arrangements,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('scraper_settings', function (Blueprint $table) {
            $table->dropColumn(['preferred_state', 'work_arrangements']);
        });
    }
};
