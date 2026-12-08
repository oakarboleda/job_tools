<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfileSkill extends Model
{
    use HasUlids;

    protected $fillable = ['skill', 'category', 'last_used', 'verified', 'source', 'review_notes'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
