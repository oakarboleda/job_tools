<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfileBullet extends Model
{
    use HasUlids;

    protected $fillable = ['existing_bullet', 'status', 'metrics_outcomes', 'source', 'source_location', 'documentation', 'review_notes', 'employment_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function employment(): BelongsTo
    {
        return $this->belongsTo(ProfileEmployment::class, 'employment_id');
    }
}
