<?php

namespace App\Http\Controllers;

use App\Models\JobApplication;
use App\Models\ResumeDocument;
use App\Services\ApplicationService;
use App\Services\GoogleDocsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Throwable;

class ResumePrepController extends Controller
{
    public function __construct(
        private ApplicationService $applications,
        private GoogleDocsService $docs,
    ) {}

    public function show(Request $request, JobApplication $application): Response
    {
        $this->applications->ensureOwner($request->user(), $application);
        $application->load('jobPosting');
        $settings = $request->user()->resumeSettings;
        $latest = ResumeDocument::query()
            ->where('job_application_id', $application->id)
            ->latest('id')
            ->first();

        return Inertia::render('Applications/ResumePrep', [
            'application' => [
                'id' => $application->id,
                'status' => $application->status,
                'required_qualifications' => $application->required_qualifications,
                'preferred_qualifications' => $application->preferred_qualifications,
                'job_description_snapshot' => $application->job_description_snapshot,
                'resume_version' => $application->resume_version,
                'resume_url' => $application->resume_url,
                'job' => [
                    'id' => $application->jobPosting->id,
                    'title' => $application->jobPosting->title,
                    'company' => $application->jobPosting->company,
                    'url' => $application->jobPosting->url,
                    'description' => $application->jobPosting->description,
                ],
            ],
            'settingsComplete' => (bool) $settings?->isComplete(),
            'googleConnected' => (bool) $request->user()->googleAccount,
            'defaultFolderId' => $settings?->default_output_folder_id,
            'defaultFolderName' => $settings?->default_output_folder_name,
            'latestDocument' => $latest ? [
                'generation_id' => $latest->generation_id,
                'version_label' => $latest->version_label,
                'document_url' => $latest->document_url,
                'status' => $latest->status,
                'history_logged' => $latest->history_logged,
            ] : null,
        ]);
    }

    public function library(Request $request, JobApplication $application): JsonResponse
    {
        $this->applications->ensureOwner($request->user(), $application);
        $settings = $request->user()->resumeSettings;
        if (! $settings?->isComplete()) {
            return response()->json(['message' => 'Complete résumé settings first.'], 422);
        }

        try {
            $sheets = $this->docs->loadLibrarySheets($request->user(), (string) $settings->spreadsheet_id);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['sheets' => $sheets]);
    }

    public function save(Request $request, JobApplication $application): JsonResponse
    {
        $this->applications->ensureOwner($request->user(), $application);
        $settings = $request->user()->resumeSettings;
        if (! $settings?->isComplete()) {
            return response()->json(['message' => 'Complete résumé settings first.'], 422);
        }

        $data = $request->validate([
            'generation_id' => ['required', 'uuid'],
            'version_label' => ['required', 'string', 'max:64'],
            'folder_id' => ['required', 'string', 'max:255'],
            'document_name' => ['required', 'string', 'max:500'],
            'replacements' => ['required', 'array'],
            'selection' => ['required', 'array'],
            'history' => ['required', 'array'],
            'confirm' => ['accepted'],
        ]);

        $document = ResumeDocument::query()->firstOrCreate(
            ['generation_id' => $data['generation_id']],
            [
                'user_id' => $request->user()->id,
                'job_application_id' => $application->id,
                'version_label' => $data['version_label'],
                'folder_id' => $data['folder_id'],
                'approved_snapshot' => $data['selection'],
                'status' => ResumeDocument::STATUS_PENDING,
                'history_logged' => false,
            ]
        );

        abort_unless($document->user_id === $request->user()->id, 403);

        if ($document->document_id && $document->history_logged) {
            return response()->json([
                'document' => [
                    'generation_id' => $document->generation_id,
                    'version_label' => $document->version_label,
                    'document_url' => $document->document_url,
                    'status' => $document->status,
                ],
                'duplicate' => true,
            ]);
        }

        try {
            $document = $this->docs->saveResume(
                $request->user(),
                $document,
                $settings,
                $data['folder_id'],
                $data['document_name'],
                $data['replacements'],
                $data['selection'],
            );

            if (! $document->history_logged) {
                $document = $this->docs->appendResumeHistory(
                    $request->user(),
                    $settings,
                    $data['history'],
                    $document,
                );
            }
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $application->resume_version = $document->version_label;
        $application->resume_url = $document->document_url;
        $application->save();

        return response()->json([
            'document' => [
                'generation_id' => $document->generation_id,
                'version_label' => $document->version_label,
                'document_url' => $document->document_url,
                'status' => $document->status,
                'history_logged' => $document->history_logged,
            ],
            'application_status' => $application->status,
        ]);
    }

    public function retryHistory(Request $request, JobApplication $application): JsonResponse
    {
        $this->applications->ensureOwner($request->user(), $application);
        $settings = $request->user()->resumeSettings;
        $data = $request->validate([
            'generation_id' => ['required', 'uuid'],
            'history' => ['required', 'array'],
        ]);

        $document = ResumeDocument::query()
            ->where('generation_id', $data['generation_id'])
            ->where('user_id', $request->user()->id)
            ->where('job_application_id', $application->id)
            ->firstOrFail();

        try {
            $document = $this->docs->appendResumeHistory(
                $request->user(),
                $settings,
                $data['history'],
                $document,
            );
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'document' => [
                'generation_id' => $document->generation_id,
                'history_logged' => $document->history_logged,
                'status' => $document->status,
            ],
        ]);
    }
}
