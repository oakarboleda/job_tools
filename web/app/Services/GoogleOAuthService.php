<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserGoogleAccount;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class GoogleOAuthService
{
    public function authorizationUrl(string $state): string
    {
        $query = http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => config('services.google.redirect_uri'),
            'response_type' => 'code',
            'scope' => implode(' ', config('services.google.scopes', [])),
            'access_type' => 'offline',
            'include_granted_scopes' => 'true',
            'prompt' => 'consent',
            'state' => $state,
        ]);

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.$query;
    }

    public function exchangeCode(User $user, string $code): UserGoogleAccount
    {
        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'redirect_uri' => config('services.google.redirect_uri'),
            'grant_type' => 'authorization_code',
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Google token exchange failed.');
        }

        $data = $response->json();
        $accessToken = (string) ($data['access_token'] ?? '');
        $refreshToken = (string) ($data['refresh_token'] ?? '');
        $expiresIn = (int) ($data['expires_in'] ?? 3600);
        $scope = (string) ($data['scope'] ?? '');

        $profile = Http::withToken($accessToken)
            ->get('https://www.googleapis.com/oauth2/v2/userinfo');

        $existing = $user->googleAccount;
        $attrs = [
            'google_user_id' => $profile->json('id'),
            'email' => $profile->json('email'),
            'access_token' => $accessToken,
            'token_expires_at' => now()->addSeconds(max(60, $expiresIn - 60)),
            'scopes' => $scope !== '' ? explode(' ', $scope) : config('services.google.scopes'),
        ];

        if ($refreshToken !== '') {
            $attrs['refresh_token'] = $refreshToken;
        } elseif (! $existing?->refresh_token) {
            throw new RuntimeException('Google did not return a refresh token. Reconnect with consent.');
        }

        return UserGoogleAccount::query()->updateOrCreate(
            ['user_id' => $user->id],
            $attrs,
        );
    }

    public function accessTokenFor(User $user): string
    {
        $account = $user->googleAccount;
        if (! $account || ! $account->refresh_token) {
            throw new RuntimeException('Connect Google Drive in résumé settings first.');
        }

        if ($account->access_token && $account->token_expires_at?->isFuture()) {
            return $account->access_token;
        }

        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'refresh_token' => $account->refresh_token,
            'grant_type' => 'refresh_token',
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Google token refresh failed. Reconnect Google Drive.');
        }

        $data = $response->json();
        $account->access_token = (string) $data['access_token'];
        $account->token_expires_at = now()->addSeconds(max(60, (int) ($data['expires_in'] ?? 3600) - 60));
        $account->save();

        return $account->access_token;
    }

    public function disconnect(User $user): void
    {
        $user->googleAccount?->delete();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public function listFolderChildren(User $user, string $parentId = 'root', ?string $mimeType = null): array
    {
        $token = $this->accessTokenFor($user);
        $q = sprintf("'%s' in parents and trashed = false", addslashes($parentId));
        if ($mimeType) {
            $q .= sprintf(" and mimeType = '%s'", addslashes($mimeType));
        }

        $response = Http::withToken($token)->get('https://www.googleapis.com/drive/v3/files', [
            'q' => $q,
            'fields' => 'files(id,name,mimeType)',
            'pageSize' => 100,
            'orderBy' => 'folder,name',
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Could not list Google Drive items.');
        }

        return collect($response->json('files') ?? [])
            ->map(fn (array $file) => [
                'id' => (string) $file['id'],
                'name' => (string) $file['name'],
                'mimeType' => (string) ($file['mimeType'] ?? ''),
            ])
            ->values()
            ->all();
    }

    public function createState(): string
    {
        return Str::random(40);
    }
}
