<?php

namespace App\Http\Controllers;

use App\Models\CoverLetterDocument;
use App\Models\JobApplication;
use App\Services\ApplicationService;
use App\Services\GoogleDocsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class CoverLetterController extends Controller
{
    public function __construct(
        private ApplicationService $applications,
        private GoogleDocsService $docs,
    ) {}

    public function show(Request $request, JobApplication $application): Response
    {
        $this->applications->ensureOwner($request->user(), $application);
        $application->load('jobPosting');
        $profile = $request->user()->applicantProfile;

        $body = $this->defaultLetter(
            $application->jobPosting->company,
            $application->jobPosting->title,
            $profile?->first_name,
            $profile?->last_name,
        );

        return Inertia::render('Applications/CoverLetter', [
            'application' => [
                'id' => $application->id,
                'cover_letter_url' => $application->cover_letter_url,
                'job' => [
                    'title' => $application->jobPosting->title,
                    'company' => $application->jobPosting->company,
                ],
            ],
            'defaultFolderId' => $request->user()->resumeSettings?->default_output_folder_id,
            'defaultText' => $body,
            'googleConnected' => (bool) $request->user()->googleAccount,
        ]);
    }

    public function store(Request $request, JobApplication $application): RedirectResponse
    {
        $this->applications->ensureOwner($request->user(), $application);
        $application->load('jobPosting');

        $data = $request->validate([
            'folder_id' => ['required', 'string', 'max:255'],
            'text' => ['required', 'string', 'max:20000'],
        ]);

        $fileName = sprintf(
            'Cover Letter - %s - %s.txt',
            $application->jobPosting->company,
            $application->jobPosting->title,
        );

        try {
            $saved = $this->docs->saveCoverLetterText(
                $request->user(),
                $data['folder_id'],
                $fileName,
                $data['text'],
            );
        } catch (Throwable $e) {
            return back()->with('success', $e->getMessage());
        }

        CoverLetterDocument::query()->create([
            'user_id' => $request->user()->id,
            'job_application_id' => $application->id,
            'drive_file_id' => $saved['id'],
            'drive_file_url' => $saved['url'],
            'folder_id' => $data['folder_id'],
            'file_name' => $saved['name'],
        ]);

        $application->cover_letter_url = $saved['url'];
        $application->save();

        return back()->with('success', 'Cover letter saved to Google Drive.');
    }

    private function defaultLetter(string $company, string $role, ?string $firstName, ?string $lastName): string
    {
        $name = trim(($firstName ?? '').' '.($lastName ?? '')) ?: 'Applicant';

        return "Dear Hiring Team,\n\n".
            "I am writing to express my interest in the {$role} role at {$company}. ".
            "I would welcome the opportunity to contribute and learn more about your team.\n\n".
            "Thank you for your consideration.\n\n".
            "Sincerely,\n{$name}\n";
    }
}
