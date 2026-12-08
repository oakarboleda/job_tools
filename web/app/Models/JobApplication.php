<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
        'interest',
        'industry',
        'notes',
        'required_qualifications',
        'preferred_qualifications',
        'job_description_snapshot',
        'resume_version',
        'resume_url',
        'cover_letter_url',
        'local_id',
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

    public function resumeDocuments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ResumeDocument::class);
    }

    public function trackerCells(): HasMany
    {
        return $this->hasMany(TrackerCell::class);
    }
}

