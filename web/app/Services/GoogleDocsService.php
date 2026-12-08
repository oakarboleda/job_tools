<?php

namespace App\Services;

use App\Models\ResumeDocument;
use App\Models\User;
use App\Models\UserResumeSetting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleDocsService
{
    public function __construct(private GoogleOAuthService $google) {}

    /**
     * @param  array<string, mixed>  $selection
     */
    public function saveResume(
        User $user,
        ResumeDocument $document,
        UserResumeSetting $settings,
        string $folderId,
        string $documentName,
        array $replacements,
        array $selection,
    ): ResumeDocument {
        if ($document->document_id && $document->status !== ResumeDocument::STATUS_PENDING) {
            return $document;
        }

        $token = $this->google->accessTokenFor($user);

        if (! $document->document_id) {
            $copy = Http::withToken($token)->post(
                'https://www.googleapis.com/drive/v3/files/'.urlencode($settings->template_doc_id).'/copy',
                [
                    'name' => $documentName,
                    'parents' => [$folderId],
                ]
            );

            if (! $copy->successful()) {
                throw new RuntimeException('Could not copy the résumé template in Google Drive.');
            }

            $document->document_id = (string) $copy->json('id');
            $document->folder_id = $folderId;
            $document->document_url = 'https://docs.google.com/document/d/'.$document->document_id.'/edit';
            $document->approved_snapshot = $selection;
            $document->save();
        }

        $requests = [];
        foreach ($replacements as $placeholder => $text) {
            $requests[] = [
                'replaceAllText' => [
                    'containsText' => ['text' => $placeholder, 'matchCase' => true],
                    'replaceText' => (string) $text,
                ],
            ];
        }

        if ($requests !== []) {
            $update = Http::withToken($token)->post(
                'https://docs.googleapis.com/v1/documents/'.urlencode((string) $document->document_id).':batchUpdate',
                ['requests' => $requests]
            );

            if (! $update->successful()) {
                Http::withToken($token)->patch(
                    'https://www.googleapis.com/drive/v3/files/'.urlencode((string) $document->document_id),
                    ['name' => 'INCOMPLETE — '.$documentName]
                );
                throw new RuntimeException('Could not write résumé placeholders into the Google Doc.');
            }
        }

        $document->status = ResumeDocument::STATUS_SAVED;
        $document->save();

        return $document;
    }

    /**
     * @param  array<string, mixed>  $historyRow
     */
    public function appendResumeHistory(User $user, UserResumeSetting $settings, array $historyRow, ResumeDocument $document): ResumeDocument
    {
        $token = $this->google->accessTokenFor($user);
        $values = [[
            $historyRow['resumeId'] ?? $document->generation_id,
            $historyRow['company'] ?? '',
            $historyRow['targetTitle'] ?? '',
            $historyRow['date'] ?? now('America/Chicago')->toDateString(),
            $historyRow['document'] ?? $document->document_url,
            $historyRow['selectedSkillIds'] ?? '',
            $historyRow['selectedBulletIds'] ?? '',
            $historyRow['summaryId'] ?? '',
            $historyRow['jobPostingUrl'] ?? '',
            $historyRow['status'] ?? 'Generated',
            $historyRow['notes'] ?? '',
        ]];

        $response = Http::withToken($token)->post(
            'https://sheets.googleapis.com/v4/spreadsheets/'.urlencode((string) $settings->spreadsheet_id).'/values/Resume History!A:K:append',
            [
                'valueInputOption' => 'USER_ENTERED',
                'insertDataOption' => 'INSERT_ROWS',
                'values' => $values,
            ]
        );

        // Sheets append uses query params
        if (! $response->successful()) {
            $response = Http::withToken($token)->withQueryParameters([
                'valueInputOption' => 'USER_ENTERED',
                'insertDataOption' => 'INSERT_ROWS',
            ])->post(
                'https://sheets.googleapis.com/v4/spreadsheets/'.urlencode((string) $settings->spreadsheet_id).'/values/Resume%20History!A:K:append',
                ['values' => $values]
            );
        }

        if (! $response->successful()) {
            $document->status = ResumeDocument::STATUS_HISTORY_FAILED;
            $document->history_logged = false;
            $document->save();
            throw new RuntimeException('Résumé Doc saved but history logging failed. Retry history logging.');
        }

        $document->history_logged = true;
        $document->status = ResumeDocument::STATUS_SAVED;
        $document->save();

        return $document;
    }

    /**
     * @return array<string, array<int, array<int, string>>>
     */
    public function loadLibrarySheets(User $user, string $spreadsheetId): array
    {
        $token = $this->google->accessTokenFor($user);
        $ranges = [
            'Job Titles',
            'Keyword Bank',
            'Technical Skills',
            'Employment',
            'Experience Bullets',
            'Bullet Keywords',
            'Summaries',
            'Resume History',
        ];

        $response = Http::withToken($token)->get(
            'https://sheets.googleapis.com/v4/spreadsheets/'.urlencode($spreadsheetId).'/values:batchGet',
            ['ranges' => $ranges]
        );

        if (! $response->successful()) {
            throw new RuntimeException('Could not load the content library spreadsheet.');
        }

        $out = [];
        foreach ($response->json('valueRanges') ?? [] as $range) {
            $title = (string) ($range['range'] ?? '');
            $name = explode('!', $title)[0] ?? $title;
            $name = trim($name, "'");
            $out[$name] = $range['values'] ?? [];
        }

        return $out;
    }

    public function saveCoverLetterText(User $user, string $folderId, string $fileName, string $text): array
    {
        $token = $this->google->accessTokenFor($user);
        $boundary = 'careersift_'.bin2hex(random_bytes(8));
        $metadata = json_encode([
            'name' => $fileName,
            'parents' => [$folderId],
            'mimeType' => 'text/plain',
        ], JSON_THROW_ON_ERROR);

        $body = "--{$boundary}\r\n".
            "Content-Type: application/json; charset=UTF-8\r\n\r\n".
            $metadata."\r\n".
            "--{$boundary}\r\n".
            "Content-Type: text/plain; charset=UTF-8\r\n\r\n".
            $text."\r\n".
            "--{$boundary}--";

        $response = Http::withToken($token)
            ->withBody($body, 'multipart/related; boundary='.$boundary)
            ->post('https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id,name,webViewLink');

        if (! $response->successful()) {
            throw new RuntimeException('Could not save the cover letter to Google Drive.');
        }

        return [
            'id' => (string) $response->json('id'),
            'name' => (string) $response->json('name'),
            'url' => (string) ($response->json('webViewLink') ?? ''),
        ];
    }
}
