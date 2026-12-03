<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AtsBoard extends Model
{
    protected $fillable = [
        'ats',
        'slug',
        'board_url',
        'api_url',
        'open_jobs',
        'is_active',
        'last_discovered_at',
        'last_checked_at',
    ];

    protected function casts(): array
    {
        return [
            'open_jobs' => 'integer',
            'is_active' => 'boolean',
            'last_discovered_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }

    public function jobPostings(): HasMany
    {
        return $this->hasMany(JobPosting::class);
    }

    public function toScraperArray(): array
    {
        return [
            'ats' => $this->ats,
            'slug' => $this->slug,
            'board_url' => $this->board_url ?? '',
            'api_url' => $this->api_url ?? '',
            'open_jobs' => $this->open_jobs,
        ];
    }
}
