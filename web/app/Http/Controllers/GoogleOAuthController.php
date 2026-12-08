<?php

namespace App\Http\Controllers;

use App\Services\GoogleOAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

class GoogleOAuthController extends Controller
{
    public function __construct(private GoogleOAuthService $google) {}

    public function redirect(Request $request): RedirectResponse
    {
        if (! filled(config('services.google.client_id')) || ! filled(config('services.google.client_secret'))) {
            return redirect()
                ->route('resume-settings.edit')
                ->with('success', 'Add GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET to your local .env first.');
        }

        $state = $this->google->createState();
        $request->session()->put('google_oauth_state', $state);

        return redirect()->away($this->google->authorizationUrl($state));
    }

    public function callback(Request $request): RedirectResponse
    {
        $state = (string) $request->query('state', '');
        $expected = (string) $request->session()->pull('google_oauth_state', '');
        if ($state === '' || ! hash_equals($expected, $state)) {
            return redirect()->route('resume-settings.edit')->with('success', 'Google OAuth state mismatch. Try again.');
        }

        $code = (string) $request->query('code', '');
        if ($code === '') {
            return redirect()->route('resume-settings.edit')->with('success', 'Google authorization was cancelled.');
        }

        try {
            $this->google->exchangeCode($request->user(), $code);
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('resume-settings.edit')->with('success', 'Google authorization failed: '.$e->getMessage());
        }

        return redirect()->route('resume-settings.edit')->with('success', 'Google Drive connected.');
    }

    public function disconnect(Request $request): RedirectResponse
    {
        $this->google->disconnect($request->user());

        return back()->with('success', 'Google Drive disconnected.');
    }

    public function listFolders(Request $request): JsonResponse
    {
        $data = $request->validate([
            'parentId' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $items = $this->google->listFolderChildren(
                $request->user(),
                $data['parentId'] ?? 'root',
                'application/vnd.google-apps.folder'
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['items' => $items]);
    }

    public function listFiles(Request $request): JsonResponse
    {
        $data = $request->validate([
            'parentId' => ['nullable', 'string', 'max:255'],
            'mimeType' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $items = $this->google->listFolderChildren(
                $request->user(),
                $data['parentId'] ?? 'root',
                $data['mimeType'] ?? null,
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['items' => $items]);
    }
}
