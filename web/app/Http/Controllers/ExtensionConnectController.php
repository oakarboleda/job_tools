<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ExtensionConnectController extends Controller
{
    public function show(Request $request): Response
    {
        $redirectUri = (string) $request->query('redirect_uri', '');

        return Inertia::render('Extension/Connect', [
            'redirectUri' => $redirectUri,
            'appUrl' => config('app.url'),
            'user' => [
                'id' => $request->user()->id,
                'name' => $request->user()->name,
                'email' => $request->user()->email,
            ],
        ]);
    }

    public function store(Request $request): SymfonyResponse
    {
        $data = $request->validate([
            'redirect_uri' => ['required', 'string', 'max:2000'],
        ]);

        $redirectUri = trim($data['redirect_uri']);
        if (! $this->isAllowedRedirectUri($redirectUri)) {
            throw ValidationException::withMessages([
                'redirect_uri' => 'Redirect URI must be this extension’s chrome.identity URL (https://<id>.chromiumapp.org/).',
            ]);
        }

        $user = $request->user();

        // Account switch / re-auth: drop prior companion tokens for this Laravel user.
        $user->tokens()->where('name', 'chrome-extension')->delete();

        $token = $user->createToken('chrome-extension', ['extension'])->plainTextToken;

        $separator = str_contains($redirectUri, '#') ? '&' : '#';
        $callback = $redirectUri.$separator.http_build_query([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user_id' => (string) $user->id,
        ]);

        // Inertia XHR cannot follow an external chrome.identity redirect; force a full visit.
        if ($request->header('X-Inertia')) {
            return Inertia::location($callback);
        }

        return redirect()->away($callback);
    }

    public function isAllowedRedirectUri(string $uri): bool
    {
        $uri = trim($uri);
        if ($uri === '') {
            return false;
        }

        $configured = trim((string) (config('services.extension.connect_redirect') ?? ''));
        if ($configured !== '' && str_starts_with($uri, rtrim($configured, '/'))) {
            return true;
        }

        // chrome.identity.getRedirectURL() → https://<extension-id>.chromiumapp.org/
        return (bool) preg_match(
            '#^https://[a-p]{32}\.chromiumapp\.org/?$#',
            $uri
        );
    }
}
