<?php

namespace App\Services;

use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\User;
use App\Models\UserJobMatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApplicationService
{
    public function __construct(private JobIdentityResolver $identity) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function upsertForUser(User $user, JobPosting $posting, array $attributes = []): JobApplication
    {
        $status = (string) ($attributes['status'] ?? 'saved');
        if (! array_key_exists($status, JobApplication::STATUSES)) {
            throw ValidationException::withMessages(['status' => 'Invalid application status.']);
        }

        return DB::transaction(function () use ($user, $posting, $attributes, $status) {
            $existing = JobApplication::query()
                ->where('user_id', $user->id)
                ->where('job_posting_id', $posting->id)
                ->first();

            $payload = [
                'status' => $status,
                'interest' => $attributes['interest'] ?? $existing?->interest,
                'industry' => $attributes['industry'] ?? $existing?->industry,
                'notes' => $attributes['notes'] ?? $existing?->notes,
                'required_qualifications' => $attributes['required_qualifications'] ?? $existing?->required_qualifications,
                'preferred_qualifications' => $attributes['preferred_qualifications'] ?? $existing?->preferred_qualifications,
                'job_description_snapshot' => $attributes['job_description_snapshot'] ?? $existing?->job_description_snapshot,
                'resume_version' => $attributes['resume_version'] ?? $existing?->resume_version,
                'resume_url' => $attributes['resume_url'] ?? $existing?->resume_url,
                'cover_letter_url' => $attributes['cover_letter_url'] ?? $existing?->cover_letter_url,
                'local_id' => $attributes['local_id'] ?? $existing?->local_id,
                'applied_at' => $status === 'applied'
                    ? ($existing?->applied_at ?? now())
                    : $existing?->applied_at,
            ];

            return JobApplication::query()->updateOrCreate(
                ['user_id' => $user->id, 'job_posting_id' => $posting->id],
                $payload,
            );
        });
    }

    /**
     * Capture a job from the extension into a shared posting + private application.
     *
     * @param  array<string, mixed>  $payload
     * @return array{application: JobApplication|null, posting: JobPosting|null, ambiguous: bool, review_id: int|null}
     */
    public function captureFromExtension(User $user, array $payload): array
    {
        $resolved = $this->identity->resolve([
            'url' => $payload['url'] ?? '',
            'title' => $payload['role'] ?? $payload['title'] ?? '',
            'company' => $payload['company'] ?? '',
            'ats' => $payload['ats'] ?? null,
            'external_id' => $payload['external_id'] ?? null,
            'requisition_id' => $payload['requisition_id'] ?? null,
            'location' => $payload['location'] ?? null,
            'description' => $payload['jobDescription'] ?? $payload['description'] ?? null,
            'source' => $payload['source'] ?? 'Extension',
        ], $user);

        if ($resolved['ambiguous']) {
            return [
                'application' => null,
                'posting' => null,
                'ambiguous' => true,
                'review_id' => $resolved['review']?->id,
            ];
        }

        if (! $resolved['posting']) {
            throw ValidationException::withMessages(['url' => 'A job URL and title/role are required.']);
        }

        UserJobMatch::recordForUser($user->id, [(int) $resolved['posting']->id]);

        $application = $this->upsertForUser($user, $resolved['posting'], [
            'status' => $this->mapStatus((string) ($payload['status'] ?? 'saved')),
            'interest' => $payload['interest'] ?? null,
            'industry' => $payload['industry'] ?? null,
            'required_qualifications' => $payload['requiredQualifications'] ?? $payload['required_qualifications'] ?? null,
            'preferred_qualifications' => $payload['preferredQualifications'] ?? $payload['preferred_qualifications'] ?? null,
            'job_description_snapshot' => $payload['jobDescription'] ?? $payload['job_description_snapshot'] ?? null,
            'resume_version' => $payload['resumeVersion'] ?? $payload['resume_version'] ?? null,
            'resume_url' => $payload['resumeUrl'] ?? $payload['resume_url'] ?? null,
            'local_id' => $payload['id'] ?? $payload['local_id'] ?? null,
            'notes' => $payload['notes'] ?? null,
        ]);

        return [
            'application' => $application,
            'posting' => $resolved['posting'],
            'ambiguous' => false,
            'review_id' => null,
        ];
    }

    public function mapStatus(string $status): string
    {
        $normalized = strtolower(trim($status));
        $map = [
            'saved' => 'saved',
            'applied' => 'applied',
            'interviewing' => 'interviewing',
            'interview' => 'interviewing',
            'offer' => 'offer',
            'rejected' => 'rejected',
            'withdrawn' => 'dismissed',
            'dismissed' => 'dismissed',
        ];

        return $map[$normalized] ?? 'saved';
    }

    public function ensureOwner(User $user, JobApplication $application): void
    {
        abort_unless($application->user_id === $user->id, 403);
    }
}
