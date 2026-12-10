<?php

namespace App\Http\Controllers;

use App\Models\ProfileResumeImport;
use App\Models\ResumeDocument;
use App\Services\ProfileLibrarySchema;
use App\Services\ProfileLibraryService;
use App\Services\ProfileResumeImporter;
use App\Services\ProfileService;
use App\Services\ResumeImportException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function __construct(private ProfileService $profiles) {}

    public function edit(Request $request, ProfileLibraryService $libraries): Response
    {
        $user = $request->user();
        $profile = $user->applicantProfile;
        $library = $libraries->load($user);

        return Inertia::render('Profile/Edit', [
            'library' => $library,
            'documents' => fn () => ResumeDocument::historyFor($user),
            'libraryVersion' => $libraries->version($library),
            'imports' => $user->profileResumeImports()->latest('id')->limit(10)
                ->get(['id', 'original_filename', 'status', 'error', 'created_at']),
            'profile' => [
                'firstName' => $profile?->first_name,
                'lastName' => $profile?->last_name,
                'email' => $profile?->email ?? $request->user()->email,
                'phone' => $profile?->phone,
                'city' => $profile?->city,
                'state' => $profile?->state,
                'postalCode' => $profile?->postal_code,
                'country' => $profile?->country,
                'linkedin' => $profile?->linkedin,
                'github' => $profile?->github,
                'website' => $profile?->website,
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'firstName' => ['nullable', 'string', 'max:120'],
            'lastName' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'postalCode' => ['nullable', 'string', 'max:32'],
            'country' => ['nullable', 'string', 'max:120'],
            'linkedin' => ['nullable', 'string', 'max:500'],
            'github' => ['nullable', 'string', 'max:500'],
            'website' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        DB::transaction(function () use ($user, $data): void {
            $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $this->profiles->upsert($user, $data);
        });

        return back()->with('success', 'Profile saved.');
    }

    public function uploadResume(Request $request, ProfileResumeImporter $importer): RedirectResponse
    {
        $request->validate([
            'resume' => ['required', 'file', 'extensions:pdf,docx,txt', 'max:5120'],
        ]);

        $file = $request->file('resume');
        $extensions = [
            'pdf' => ['application/pdf'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'txt' => ['text/plain'],
        ];
        if (! in_array($file->getMimeType(), $extensions[strtolower($file->getClientOriginalExtension())] ?? [], true)) {
            throw ValidationException::withMessages(['resume' => 'The file contents must match the PDF, DOCX, or TXT extension.']);
        }

        try {
            $importer->import($request->user(), $file);
        } catch (ResumeImportException $exception) {
            throw ValidationException::withMessages(['resume' => $exception->getMessage()]);
        }

        return to_route('profile.edit')->with('success', 'Resume imported.');
    }

    public function destroyResumeImport(Request $request, ProfileResumeImport $import): RedirectResponse
    {
        abort_unless($import->user_id === $request->user()->id && $import->status === 'failed', 404);

        Storage::disk('profile-resumes')->delete($import->storage_path);
        $import->delete();

        return back();
    }

    public function updateLibrary(Request $request, ProfileLibraryService $libraries): RedirectResponse
    {
        $data = $request->validate([
            'library' => ['required', 'array'],
            'version' => ['nullable', 'string', 'size:64'],
        ]);
        $libraries->replace($request->user(), ProfileLibrarySchema::validate($data['library']), $data['version'] ?? null);

        return to_route('profile.edit')->with('success', 'Profile library saved.');
    }
}
