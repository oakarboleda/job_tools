<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfileBulletKeyword extends Model
{
    use HasUlids;

    protected $fillable = ['mapping_status', 'source', 'bullet_id', 'keyword_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bullet(): BelongsTo
    {
        return $this->belongsTo(ProfileBullet::class, 'bullet_id');
    }

    public function keyword(): BelongsTo
    {
        return $this->belongsTo(ProfileKeyword::class, 'keyword_id');
    }
}
