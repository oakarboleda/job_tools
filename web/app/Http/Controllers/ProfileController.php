<?php

namespace App\Http\Controllers;

use App\Services\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function __construct(private ProfileService $profiles) {}

    public function edit(Request $request): Response
    {
        $profile = $request->user()->applicantProfile;

        return Inertia::render('Profile/Edit', [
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

        $this->profiles->upsert($request->user(), $data);

        return back()->with('success', 'Profile saved.');
    }
}
