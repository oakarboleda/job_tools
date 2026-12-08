<?php

namespace App\Services;

use App\Models\ApplicantProfile;
use App\Models\User;

class ProfileService
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function upsert(User $user, array $input): ApplicantProfile
    {
        $mapped = [
            'first_name' => $input['first_name'] ?? $input['firstName'] ?? null,
            'last_name' => $input['last_name'] ?? $input['lastName'] ?? null,
            'email' => $input['email'] ?? null,
            'phone' => $input['phone'] ?? null,
            'city' => $input['city'] ?? null,
            'state' => $input['state'] ?? null,
            'postal_code' => $input['postal_code'] ?? $input['postalCode'] ?? null,
            'country' => $input['country'] ?? null,
            'linkedin' => $input['linkedin'] ?? null,
            'github' => $input['github'] ?? null,
            'website' => $input['website'] ?? null,
        ];

        foreach ($mapped as $key => $value) {
            if (is_string($value)) {
                $mapped[$key] = trim($value) !== '' ? trim($value) : null;
            }
        }

        return ApplicantProfile::query()->updateOrCreate(
            ['user_id' => $user->id],
            $mapped,
        );
    }

    public function autofillFor(User $user): array
    {
        $profile = $user->applicantProfile;

        if (! $profile) {
            return [
                'firstName' => null,
                'lastName' => null,
                'email' => $user->email,
                'phone' => null,
                'city' => null,
                'state' => null,
                'postalCode' => null,
                'country' => null,
                'linkedin' => null,
                'github' => null,
                'website' => null,
            ];
        }

        return $profile->autofillPayload();
    }
}
