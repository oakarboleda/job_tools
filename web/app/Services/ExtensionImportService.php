<?php

namespace App\Services;

use App\Models\ExtensionImportBatch;
use App\Models\ExtensionImportItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

class ExtensionImportService
{
    public function __construct(
        private ApplicationService $applications,
        private ProfileService $profiles,
    ) {}

    /**
     * @param  array{jobs?: array<int, array<string, mixed>>, applicant?: array<string, mixed>, resumeLibrary?: array<string, mixed>}  $payload
     * @return array{batch_id: null, items: array<int, array<string, mixed>>, summary: array<string, int>, will_import_profile: bool, will_import_resume_settings: bool}
     */
    public function preview(User $user, array $payload): array
    {
        try {
            return DB::transaction(function () use ($user, $payload) {
                $result = $this->runImport($user, $payload, persistBatch: false);
                DB::rollBack();

                return [
                    'batch_id' => null,
                    'items' => $result['items'],
                    'summary' => $result['summary'],
                    'will_import_profile' => isset($payload['applicant']) && is_array($payload['applicant']),
                    'will_import_resume_settings' => isset($payload['resumeLibrary']) && is_array($payload['resumeLibrary']),
                ];
            });
        } catch (Throwable $e) {
            // Some drivers finalize the rollback via exception; rethrow unexpected errors.
            if ($e->getMessage() !== '' && ! str_contains($e->getMessage(), 'Rollback')) {
                throw $e;
            }

            throw $e;
        }
    }

    /**
     * @param  array{jobs?: array<int, array<string, mixed>>, applicant?: array<string, mixed>, resumeLibrary?: array<string, mixed>}  $payload
     * @return array{batch_id: int, items: array<int, array<string, mixed>>, summary: array<string, int>}
     */
    public function commit(User $user, array $payload): array
    {
        return DB::transaction(fn () => $this->runImport($user, $payload, persistBatch: true));
    }

    /**
     * @param  array{jobs?: array<int, array<string, mixed>>, applicant?: array<string, mixed>, resumeLibrary?: array<string, mixed>}  $payload
     * @return array{batch_id: int|null, items: array<int, array<string, mixed>>, summary: array<string, int>}
     */
    private function runImport(User $user, array $payload, bool $persistBatch): array
    {
        $batch = null;
        if ($persistBatch) {
            $batch = ExtensionImportBatch::query()->create([
                'user_id' => $user->id,
                'status' => 'importing',
            ]);
        }

        $items = [];
        $summary = ['create' => 0, 'update' => 0, 'link' => 0, 'needs_review' => 0, 'skip' => 0];

        if ($persistBatch && isset($payload['applicant']) && is_array($payload['applicant'])) {
            $this->profiles->upsert($user, $payload['applicant']);
        }

        if ($persistBatch && isset($payload['resumeLibrary']) && is_array($payload['resumeLibrary'])) {
            $user->resumeSettings()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'spreadsheet_id' => $payload['resumeLibrary']['spreadsheetId'] ?? null,
                    'spreadsheet_name' => $payload['resumeLibrary']['spreadsheetName'] ?? null,
                    'template_doc_id' => $payload['resumeLibrary']['templateDocId'] ?? null,
                    'template_doc_name' => $payload['resumeLibrary']['templateDocName'] ?? null,
                    'default_output_folder_id' => $payload['resumeLibrary']['defaultOutputFolderId'] ?? null,
                    'default_output_folder_name' => $payload['resumeLibrary']['defaultOutputFolderName'] ?? null,
                    'source_folder_id' => $payload['resumeLibrary']['sourceFolderId'] ?? null,
                    'source_folder_name' => $payload['resumeLibrary']['sourceFolderName'] ?? null,
                ]
            );
        }

        foreach ($payload['jobs'] ?? [] as $job) {
            if (! is_array($job)) {
                continue;
            }

            $localId = (string) ($job['id'] ?? '');
            if ($localId === '') {
                $summary['skip']++;
                $items[] = ['local_id' => null, 'action' => 'skip', 'reason' => 'missing_local_id'];
                continue;
            }

            $existingImport = ExtensionImportItem::query()
                ->where('user_id', $user->id)
                ->where('local_id', $localId)
                ->first();

            $result = $this->applications->captureFromExtension($user, $job);

            if ($result['ambiguous']) {
                $summary['needs_review']++;
                if ($persistBatch && $batch) {
                    ExtensionImportItem::query()->updateOrCreate(
                        ['user_id' => $user->id, 'local_id' => $localId],
                        [
                            'batch_id' => $batch->id,
                            'action' => 'needs_review',
                            'payload' => $job,
                        ]
                    );
                }
                $items[] = [
                    'local_id' => $localId,
                    'action' => 'needs_review',
                    'review_id' => $result['review_id'],
                    'company' => $job['company'] ?? null,
                    'role' => $job['role'] ?? null,
                ];
                continue;
            }

            $action = $existingImport ? 'update' : ($result['application']?->wasRecentlyCreated ? 'create' : 'link');
            if ($action === 'create') {
                $summary['create']++;
            } elseif ($action === 'update') {
                $summary['update']++;
            } else {
                $summary['link']++;
            }

            if ($persistBatch && $batch) {
                ExtensionImportItem::query()->updateOrCreate(
                    ['user_id' => $user->id, 'local_id' => $localId],
                    [
                        'batch_id' => $batch->id,
                        'job_application_id' => $result['application']?->id,
                        'job_posting_id' => $result['posting']?->id,
                        'action' => $action,
                        'payload' => $job,
                    ]
                );
            }

            $items[] = [
                'local_id' => $localId,
                'action' => $action,
                'job_application_id' => $result['application']?->id,
                'job_posting_id' => $result['posting']?->id,
                'company' => $job['company'] ?? null,
                'role' => $job['role'] ?? null,
            ];
        }

        if ($persistBatch && $batch) {
            $batch->update([
                'status' => 'completed',
                'created_count' => $summary['create'],
                'updated_count' => $summary['update'] + $summary['link'],
                'skipped_count' => $summary['skip'],
                'needs_review_count' => $summary['needs_review'],
                'summary' => $summary,
            ]);
        }

        return [
            'batch_id' => $batch?->id,
            'items' => $items,
            'summary' => $summary,
        ];
    }
}
