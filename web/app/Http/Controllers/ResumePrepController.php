<?php

namespace App\Http\Controllers;

use App\Models\JobApplication;
use App\Models\ResumeDocument;
use App\Services\ApplicationService;
use App\Services\GoogleDocsService;
use App\Services\ProfileLibraryService;
use App\Services\ResumeAnalytics;
use App\Services\ResumeDocxExporter;
use App\Services\ResumeTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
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

    public function index(Request $request): Response
    {
        return Inertia::render('Resumes/Index', [
            'documents' => ResumeDocument::historyFor($request->user()),
        ]);
    }

    public function metrics(Request $request, ResumeAnalytics $analytics): Response
    {
        $user = $request->user();

        return Inertia::render('Resumes/Metrics', [
            'analytics' => $analytics->summarize($user, ResumeDocument::historyFor($user)),
        ]);
    }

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
            'titleId' => ['nullable', 'string', 'max:100'],
            'bullets' => ['present', 'list', 'max:100'],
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
        $hiddenEmployers = [];
        foreach ($library['employment'] as $role) {
            if ($this->hidden($role['status'] ?? '')) {
                $hiddenEmployers[$role['employerId']] = true;
            }
        }
        $employment = array_values(array_map(
            fn (array $role): array => array_intersect_key(
                $role,
                array_flip(['employerId', 'company', 'originalTitle', 'start', 'end', 'location', 'employmentType']),
            ),
            array_filter(
                $library['employment'],
                fn (array $role): bool => ! $this->hidden($role['status'] ?? ''),
            ),
        ));
        $selected = [];
        foreach ($data['bullets'] as $selection) {
            $bullet = $bullets[$selection['id']] ?? null;
            if (
                ! $bullet
                || ! $this->approved($bullet['status'])
                || $this->hidden($bullet['status'])
                || isset($hiddenEmployers[$bullet['employerId']])
            ) {
                throw ValidationException::withMessages(['bullets' => 'Select approved bullets from your profile.']);
            }

            $selected[] = [
                'id' => $bullet['bulletId'],
                'text' => $bullet['existingBullet'],
                'score' => round((float) $selection['score'], 2),
                'employerId' => $bullet['employerId'],
            ];
        }

        if ($employment === []) {
            throw ValidationException::withMessages(['employment' => 'Add employment in Profile before saving a résumé.']);
        }

        $job = $application->jobPosting;
        $headline = $this->resolveHeadline(
            $library['jobTitles'] ?? [],
            $data['titleId'] ?? null,
            (string) $job->title,
            (string) ($application->job_description_snapshot ?: $job->description ?: ''),
        );
        if ($headline === null) {
            throw ValidationException::withMessages([
                'titleId' => 'Add an approved job title in Profile before saving a résumé.',
            ]);
        }

        $contact = $user->applicantProfile?->autofillPayload() ?? [];
        $contact['email'] ??= $user->email;
        $summary = collect($library['summaries'])->first(fn (array $row): bool => $this->approved($row['status']));
        $skills = collect($library['skills'])->filter(fn (array $row): bool => $this->approved($row['verified']))
            ->pluck('skill')->unique()->values()->all();
        $snapshot = [
            'source' => 'profile',
            'company' => $job->company,
            'title' => $headline['jobTitle'],
            'titleId' => $headline['id'],
            'advertisedTitle' => $job->title,
            'contact' => $contact,
            'summary' => $summary['summary'] ?? '',
            'skills' => $skills,
            'employment' => $employment,
            'bullets' => $selected,
        ];
        $attributes = [
            'user_id' => $user->id,
            'job_application_id' => $application->id,
            'generation_id' => $data['generationId'],
            'version_label' => now('America/Chicago')->format('\vY.m.d').'.'.Str::substr($data['generationId'], 0, 8),
            'approved_snapshot' => $snapshot,
            'status' => ResumeDocument::STATUS_SAVED,
            'history_logged' => false,
        ];

        $latest = ResumeDocument::query()
            ->where('user_id', $user->id)
            ->where('job_application_id', $application->id)
            ->where('approved_snapshot->source', 'profile')
            ->latest('id')
            ->first();

        if ($latest) {
            $latest->fill($attributes)->save();
            $document = $latest->fresh();
        } else {
            $document = ResumeDocument::query()->create($attributes);
        }

        return response()->json(['document' => $document->historyRow()]);
    }

    public function showProfileDocument(Request $request, ResumeDocument $document, ResumeTemplate $template): Response
    {
        abort_unless($document->user_id === $request->user()->id && ($document->approved_snapshot['source'] ?? null) === 'profile', 404);

        $snapshot = $this->normalizedSnapshot($document);

        return Inertia::render('Profile/ResumeDocument', [
            'documentId' => $document->id,
            'title' => $snapshot['title'],
            'advertisedTitle' => $snapshot['advertisedTitle'] ?? null,
            'downloadUrl' => route('profile.documents.download', $document, absolute: false),
            'documentHtml' => $template->render($snapshot),
        ]);
    }

    public function downloadProfileDocument(Request $request, ResumeDocument $document, ResumeDocxExporter $exporter)
    {
        abort_unless($document->user_id === $request->user()->id && ($document->approved_snapshot['source'] ?? null) === 'profile', 404);

        $snapshot = $this->normalizedSnapshot($document);
        $company = preg_replace('/[^A-Za-z0-9]+/', '-', (string) ($snapshot['company'] ?? 'Company')) ?: 'Company';
        $headline = preg_replace('/[^A-Za-z0-9]+/', '-', (string) ($snapshot['title'] ?? 'Resume')) ?: 'Resume';
        $filename = trim($headline.'-'.$company, '-').'.docx';

        return $exporter->download($snapshot, $filename);
    }

    public function destroyDocument(Request $request, ResumeDocument $document): RedirectResponse
    {
        abort_unless($document->user_id === $request->user()->id, 404);

        $document->delete();

        return back()->with('success', 'Generated résumé deleted.');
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

    /**
     * @return array<string, mixed>
     */
    private function normalizedSnapshot(ResumeDocument $document): array
    {
        $snapshot = $document->approved_snapshot;
        if (! array_key_exists('employment', $snapshot)) {
            $employment = [];
            foreach ($snapshot['bullets'] as &$bullet) {
                $role = $bullet['employment'];
                $employment[$role['employerId']] = $role;
                $bullet['employerId'] = $role['employerId'];
                unset($bullet['employment']);
            }
            unset($bullet);
            $snapshot['employment'] = array_values($employment);
        }

        return $snapshot;
    }

    /**
     * Pick an approved profile job title for the résumé headline.
     *
     * @param  list<array<string, mixed>>  $jobTitles
     * @return array{id: string, jobTitle: string}|null
     */
    private function resolveHeadline(array $jobTitles, ?string $titleId, string $advertisedTitle, string $description): ?array
    {
        $approved = [];
        foreach ($jobTitles as $row) {
            if (! is_array($row) || ! $this->approved((string) ($row['approved'] ?? ''))) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            $jobTitle = trim((string) ($row['jobTitle'] ?? ''));
            if ($id === '' || $jobTitle === '') {
                continue;
            }
            $approved[$id] = ['id' => $id, 'jobTitle' => $jobTitle];
        }

        if ($approved === []) {
            return null;
        }

        if ($titleId !== null && $titleId !== '') {
            if (! isset($approved[$titleId])) {
                throw ValidationException::withMessages([
                    'titleId' => 'Select an approved job title from your profile library.',
                ]);
            }

            return $approved[$titleId];
        }

        $corpus = strtolower($advertisedTitle.' '.$description);
        $advertisedNorm = $this->normalizeText($advertisedTitle);
        $best = null;
        $bestScore = -1;
        foreach ($approved as $row) {
            $titleNorm = $this->normalizeText($row['jobTitle']);
            $score = $titleNorm === $advertisedNorm && $advertisedNorm !== '' ? 100 : 0;
            foreach (preg_split('/\s+/', $titleNorm) ?: [] as $token) {
                if (strlen($token) < 3) {
                    continue;
                }
                if (str_contains($corpus, $token)) {
                    $score += 8;
                }
            }
            if ($score > $bestScore || ($score === $bestScore && ($best === null || strcmp($row['id'], $best['id']) < 0))) {
                $best = $row;
                $bestScore = $score;
            }
        }

        return $best;
    }

    private function normalizeText(string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', strtolower($value)) ?? '');
    }

    private function approved(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['approved', 'yes', 'true'], true);
    }

    private function hidden(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['hidden', 'hide', 'archived', 'do not use', 'dont use', "don't use"], true);
    }
}
