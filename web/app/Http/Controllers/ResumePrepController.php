<?php

namespace App\Http\Controllers;

use App\Models\JobApplication;
use App\Models\ResumeDocument;
use App\Services\ApplicationService;
use App\Services\GoogleDocsService;
use App\Services\ProfileLibraryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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

    public function show(Request $request, JobApplication $application, ProfileLibraryService $libraries): Response
    {
        $this->applications->ensureOwner($request->user(), $application);
        $application->load('jobPosting');

        return Inertia::render('Applications/ResumePrep', [
            'profileLibrary' => $libraries->load($request->user()),
            'documents' => fn () => ResumeDocument::historyFor($request->user()),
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
        ]);
    }

    public function saveToProfile(Request $request, JobApplication $application, ProfileLibraryService $libraries): JsonResponse
    {
        $user = $request->user();
        $this->applications->ensureOwner($user, $application);
        $data = $request->validate([
            'generationId' => ['required', 'uuid'],
            'bullets' => ['required', 'list', 'min:1', 'max:100'],
            'bullets.*' => ['required', 'array:id,score'],
            'bullets.*.id' => ['required', 'string', 'max:100', 'distinct'],
            'bullets.*.score' => ['required', 'numeric', 'min:0', 'max:1000000'],
        ]);

        $existing = ResumeDocument::query()->where('generation_id', $data['generationId'])->first();
        if ($existing) {
            abort_unless($existing->user_id === $user->id && $existing->job_application_id === $application->id
                && ($existing->approved_snapshot['source'] ?? null) === 'profile', 404);

            return response()->json(['document' => $existing->historyRow()]);
        }

        $library = $libraries->load($user);
        $bullets = array_column($library['bullets'], null, 'bulletId');
        $employment = array_column($library['employment'], null, 'employerId');
        $selected = [];
        foreach ($data['bullets'] as $selection) {
            $bullet = $bullets[$selection['id']] ?? null;
            if (! $bullet || ! in_array(strtolower(trim($bullet['status'])), ['approved', 'yes', 'true'], true)) {
                throw ValidationException::withMessages(['bullets' => 'Select approved bullets from your profile.']);
            }

            $selected[] = [
                'id' => $bullet['bulletId'],
                'text' => $bullet['existingBullet'],
                'score' => round((float) $selection['score'], 2),
                'employment' => array_intersect_key(
                    $employment[$bullet['employerId']],
                    array_flip(['employerId', 'company', 'originalTitle', 'start', 'end']),
                ),
            ];
        }

        $job = $application->jobPosting;
        $contact = $user->applicantProfile?->autofillPayload() ?? [];
        $contact['email'] ??= $user->email;
        $document = ResumeDocument::query()->firstOrCreate(
            ['generation_id' => $data['generationId']],
            [
                'user_id' => $user->id,
                'job_application_id' => $application->id,
                'version_label' => now('America/Chicago')->format('\vY.m.d').'.'.Str::substr($data['generationId'], 0, 8),
                'approved_snapshot' => [
                    'source' => 'profile',
                    'company' => $job->company,
                    'title' => $job->title,
                    'contact' => $contact,
                    'bullets' => $selected,
                ],
                'status' => ResumeDocument::STATUS_SAVED,
                'history_logged' => false,
            ],
        );

        abort_unless($document->user_id === $user->id && $document->job_application_id === $application->id
            && ($document->approved_snapshot['source'] ?? null) === 'profile', 404);

        return response()->json(['document' => $document->historyRow()]);
    }

    public function showProfileDocument(Request $request, ResumeDocument $document): Response
    {
        abort_unless($document->user_id === $request->user()->id && ($document->approved_snapshot['source'] ?? null) === 'profile', 404);

        return Inertia::render('Profile/ResumeDocument', ['snapshot' => $document->approved_snapshot]);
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

        abort_unless($document->user_id === $request->user()->id && $document->job_application_id === $application->id, 403);
        abort_if(($document->approved_snapshot['source'] ?? null) === 'profile', 404);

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

        abort_if(($document->approved_snapshot['source'] ?? null) === 'profile', 404);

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
