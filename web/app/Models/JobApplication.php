<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobApplication extends Model
{
    public const STATUSES = [
        'saved' => 'Saved',
        'applied' => 'Applied',
        'interviewing' => 'Interviewing',
        'offer' => 'Offer',
        'rejected' => 'Rejected',
        'dismissed' => 'Dismissed',
    ];

    protected $fillable = [
        'user_id',
        'job_posting_id',
        'status',
        'notes',
        'applied_at',
    ];

    protected function casts(): array
    {
        return [
            'applied_at' => 'datetime',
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
}
