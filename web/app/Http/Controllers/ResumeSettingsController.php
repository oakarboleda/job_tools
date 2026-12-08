<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ResumeSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        $settings = $request->user()->resumeSettings;
        $google = $request->user()->googleAccount;

        return Inertia::render('ResumeSettings/Edit', [
            'settings' => [
                'spreadsheetId' => $settings?->spreadsheet_id,
                'spreadsheetName' => $settings?->spreadsheet_name,
                'templateDocId' => $settings?->template_doc_id,
                'templateDocName' => $settings?->template_doc_name,
                'defaultOutputFolderId' => $settings?->default_output_folder_id,
                'defaultOutputFolderName' => $settings?->default_output_folder_name,
                'sourceFolderId' => $settings?->source_folder_id,
                'sourceFolderName' => $settings?->source_folder_name,
            ],
            'googleConnected' => (bool) $google,
            'googleEmail' => $google?->email,
            'googleConfigured' => filled(config('services.google.client_id')) && filled(config('services.google.client_secret')),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'spreadsheetId' => ['nullable', 'string', 'max:255'],
            'spreadsheetName' => ['nullable', 'string', 'max:500'],
            'templateDocId' => ['nullable', 'string', 'max:255'],
            'templateDocName' => ['nullable', 'string', 'max:500'],
            'defaultOutputFolderId' => ['nullable', 'string', 'max:255'],
            'defaultOutputFolderName' => ['nullable', 'string', 'max:500'],
            'sourceFolderId' => ['nullable', 'string', 'max:255'],
            'sourceFolderName' => ['nullable', 'string', 'max:500'],
        ]);

        $request->user()->resumeSettings()->updateOrCreate(
            ['user_id' => $request->user()->id],
            [
                'spreadsheet_id' => $data['spreadsheetId'] ?? null,
                'spreadsheet_name' => $data['spreadsheetName'] ?? null,
                'template_doc_id' => $data['templateDocId'] ?? null,
                'template_doc_name' => $data['templateDocName'] ?? null,
                'default_output_folder_id' => $data['defaultOutputFolderId'] ?? null,
                'default_output_folder_name' => $data['defaultOutputFolderName'] ?? null,
                'source_folder_id' => $data['sourceFolderId'] ?? null,
                'source_folder_name' => $data['sourceFolderName'] ?? null,
            ]
        );

        return back()->with('success', 'Résumé settings saved.');
    }
}
