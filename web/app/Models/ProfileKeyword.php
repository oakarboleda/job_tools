<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfileKeyword extends Model
{
    use HasUlids;

    protected $fillable = ['primary_keyword', 'alternate_terminology', 'category', 'status', 'source'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
