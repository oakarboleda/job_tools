<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResumeDocument extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_SAVED = 'saved';

    public const STATUS_HISTORY_FAILED = 'history_failed';

    protected $fillable = [
        'user_id',
        'job_application_id',
        'generation_id',
        'version_label',
        'document_id',
        'document_url',
        'folder_id',
        'approved_snapshot',
        'status',
        'history_logged',
    ];

    protected function casts(): array
    {
        return [
            'approved_snapshot' => 'array',
            'history_logged' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function jobApplication(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class);
    }
}
