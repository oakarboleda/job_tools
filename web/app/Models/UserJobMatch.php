<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class UserJobMatch extends Model
{
    protected $fillable = [
        'user_id',
        'job_posting_id',
        'scrape_run_id',
        'first_matched_at',
        'last_matched_at',
    ];

    protected function casts(): array
    {
        return [
            'first_matched_at' => 'datetime',
            'last_matched_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }

    public function scrapeRun(): BelongsTo
    {
        return $this->belongsTo(ScrapeRun::class);
    }

    /**
     * @param  array<int, int>  $postingIds
     */
    public static function recordForUser(int $userId, array $postingIds, ?int $scrapeRunId = null): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $postingIds))));
        if ($ids === []) {
            return 0;
        }

        $now = now();
        $rows = [];
        foreach ($ids as $postingId) {
            $rows[] = [
                'user_id' => $userId,
                'job_posting_id' => $postingId,
                'scrape_run_id' => $scrapeRunId,
                'first_matched_at' => $now,
                'last_matched_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('user_job_matches')->upsert(
            $rows,
            ['user_id', 'job_posting_id'],
            ['scrape_run_id', 'last_matched_at', 'updated_at']
        );

        return count($ids);
    }
}
