<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScrapeRun extends Model
{
    public const TYPE_DISCOVER_ATS = 'discover_ats';
    public const TYPE_CHECK_ATS = 'check_ats';
    public const TYPE_AGGREGATE_SOURCE = 'aggregate_source';
    public const TYPE_WATCH_COMMON_CRAWL_INDEX = 'watch_common_crawl_index';


    public const STATUS_QUEUED = 'queued';
    public const STATUS_RUNNING = 'running';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'user_id',
        'type',
        'target',
        'status',
        'triggered_by',
        'items_scanned',
        'jobs_found',
        'jobs_created',
        'started_at',
        'finished_at',
        'output_log',
        'error_message',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'items_scanned' => 'integer',
            'jobs_found' => 'integer',
            'jobs_created' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function durationSeconds(): ?int
    {
        if (! $this->started_at) {
            return null;
        }

        $end = $this->finished_at ?? now();

        return (int) $this->started_at->diffInSeconds($end);
    }
}
