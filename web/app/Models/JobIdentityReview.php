<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobIdentityReview extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_RESOLVED = 'resolved';

    protected $fillable = [
        'user_id',
        'resolved_job_posting_id',
        'candidate_job_posting_ids',
        'reason',
        'payload',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'candidate_job_posting_ids' => 'array',
            'payload' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resolvedJobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class, 'resolved_job_posting_id');
    }
}
