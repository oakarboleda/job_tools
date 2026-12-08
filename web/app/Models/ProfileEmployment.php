<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfileEmployment extends Model
{
    use HasUlids;

    protected $fillable = ['company', 'original_title', 'start', 'end', 'location', 'employment_type', 'source', 'status', 'documentation', 'review_notes'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
