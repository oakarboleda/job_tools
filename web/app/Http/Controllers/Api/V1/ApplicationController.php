<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\JobApplication;
use App\Services\ApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApplicationController extends Controller
{
    public function __construct(private ApplicationService $applications) {}

    public function show(Request $request, JobApplication $application): JsonResponse
    {
        $this->applications->ensureOwner($request->user(), $application);
        $application->load('jobPosting');

        return response()->json([
            'application' => [
                'id' => $application->id,
                'status' => $application->status,
                'interest' => $application->interest,
                'industry' => $application->industry,
                'notes' => $application->notes,
                'required_qualifications' => $application->required_qualifications,
                'preferred_qualifications' => $application->preferred_qualifications,
                'job_description_snapshot' => $application->job_description_snapshot,
                'resume_version' => $application->resume_version,
                'resume_url' => $application->resume_url,
                'cover_letter_url' => $application->cover_letter_url,
                'resume_prep_url' => url('/applications/'.$application->id.'/resume'),
                'tracker_url' => url('/tracker?application='.$application->id),
                'job' => [
                    'id' => $application->jobPosting->id,
                    'title' => $application->jobPosting->title,
                    'company' => $application->jobPosting->company,
                    'url' => $application->jobPosting->url,
                    'location' => $application->jobPosting->location,
                ],
            ],
        ]);
    }
}
