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

    public static function historyFor(User $user): array
    {
        return self::query()->where('user_id', $user->id)
            ->whereIn('status', [self::STATUS_SAVED, self::STATUS_HISTORY_FAILED])
            ->with('jobApplication.jobPosting')->latest('id')->get()
            ->map(fn (self $document): array => $document->historyRow())->all();
    }

    public function historyRow(): array
    {
        $snapshot = $this->approved_snapshot ?? [];
        $job = $this->jobApplication->jobPosting;

        return [
            'id' => $this->id,
            'positionId' => $job->id,
            'prepareUrl' => route('applications.resume', $this->job_application_id, absolute: false),
            'version' => $this->version_label,
            'company' => $snapshot['company'] ?? $job->company,
            'title' => $snapshot['advertisedTitle'] ?? $job->title,
            'headline' => $snapshot['title'] ?? null,
            'createdAt' => $this->created_at->toIso8601String(),
            'url' => ($snapshot['source'] ?? null) === 'profile'
                ? route('profile.documents.show', $this, absolute: false)
                : $this->document_url,
            'downloadUrl' => ($snapshot['source'] ?? null) === 'profile'
                ? route('profile.documents.download', $this, absolute: false)
                : null,
            'bullets' => ($snapshot['source'] ?? null) === 'profile'
                ? array_map(fn (array $bullet): array => array_intersect_key($bullet, array_flip(['id', 'text', 'score'])), $snapshot['bullets'])
                : [],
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
