<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExtensionConnectController extends Controller
{
    public function show(Request $request): Response
    {
        $redirectUri = (string) $request->query('redirect_uri', config('services.extension.connect_redirect') ?? '');

        return Inertia::render('Extension/Connect', [
            'redirectUri' => $redirectUri,
            'appUrl' => config('app.url'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'redirect_uri' => ['nullable', 'string', 'max:2000'],
        ]);

        $token = $request->user()->createToken('chrome-extension', ['extension'])->plainTextToken;
        $redirectUri = trim((string) ($data['redirect_uri'] ?? ''));
        $allowed = (string) (config('services.extension.connect_redirect') ?? '');

        if ($redirectUri !== '' && $allowed !== '' && str_starts_with($redirectUri, rtrim($allowed, '/'))) {
            $separator = str_contains($redirectUri, '#') ? '&' : '#';

            return redirect()->away($redirectUri.$separator.http_build_query([
                'access_token' => $token,
                'token_type' => 'Bearer',
            ]));
        }

        return redirect()
            ->route('extension.connect')
            ->with('success', 'Extension token created. Paste it into the extension if the redirect was not configured.')
            ->with('extension_token', $token);
    }
}
