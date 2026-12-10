<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobPosting extends Model
{
    protected $fillable = [
        'ats_board_id',
        'source',
        'ats',
        'external_id',
        'requisition_id',
        'title',
        'company',
        'company_normalized',
        'url',
        'url_hash',
        'source_urls',
        'apply_domain',
        'location',
        'work_arrangement',
        'seniority',
        'employment_type',
        'posted_at',
        'compensation',
        'ghost_score',
        'tags',
        'description',
        'first_seen_at',
        'last_seen_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'posted_at' => 'datetime',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'is_active' => 'boolean',
            'source_urls' => 'array',
        ];
    }

    public function atsBoard(): BelongsTo
    {
        return $this->belongsTo(AtsBoard::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    public function matches(): HasMany
    {
        return $this->hasMany(UserJobMatch::class);
    }

    public function matchedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_job_matches')
            ->withPivot(['scrape_run_id', 'first_matched_at', 'last_matched_at'])
            ->withTimestamps();
    }

    public static function hashUrl(string $url): string
    {
        return hash('sha256', trim($url));
    }
}

