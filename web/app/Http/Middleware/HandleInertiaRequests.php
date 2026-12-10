<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Props shared with every Inertia page.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_admin' => $user->canViewHorizon(),
                ] : null,
                'can' => [
                    'viewHorizon' => $user?->can('viewHorizon') ?? false,
                    'startFirstAtsScrape' => $user?->canStartFirstAtsScrape() ?? false,
                ],
            ],
            'flash' => [
                'success' => $request->session()->get('success'),
                'extension_token' => $request->session()->get('extension_token'),
            ],
        ];
    }
}
