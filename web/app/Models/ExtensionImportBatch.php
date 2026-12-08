<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExtensionImportBatch extends Model
{
    protected $fillable = [
        'user_id',
        'status',
        'created_count',
        'updated_count',
        'skipped_count',
        'needs_review_count',
        'summary',
    ];

    protected function casts(): array
    {
        return [
            'summary' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ExtensionImportItem::class, 'batch_id');
    }
}
