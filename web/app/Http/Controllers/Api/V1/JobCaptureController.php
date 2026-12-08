<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JobCaptureController extends Controller
{
    public function __construct(private ApplicationService $applications) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['nullable', 'string', 'max:64'],
            'url' => ['required', 'url', 'max:2000'],
            'company' => ['required', 'string', 'max:255'],
            'role' => ['required', 'string', 'max:500'],
            'title' => ['nullable', 'string', 'max:500'],
            'industry' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:500'],
            'status' => ['nullable', 'string', 'max:32'],
            'interest' => ['nullable', 'string', 'max:32'],
            'requiredQualifications' => ['nullable', 'string'],
            'preferredQualifications' => ['nullable', 'string'],
            'jobDescription' => ['nullable', 'string'],
            'resumeVersion' => ['nullable', 'string', 'max:64'],
            'resumeUrl' => ['nullable', 'url', 'max:2000'],
            'ats' => ['nullable', 'string', 'max:64'],
            'external_id' => ['nullable', 'string', 'max:255'],
            'requisition_id' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ]);

        $result = $this->applications->captureFromExtension($request->user(), $data);

        if ($result['ambiguous']) {
            return response()->json([
                'ambiguous' => true,
                'review_id' => $result['review_id'],
                'message' => 'Multiple matching postings found. Review in CareerSift.',
            ], 409);
        }

        $application = $result['application'];
        $posting = $result['posting'];

        return response()->json([
            'ambiguous' => false,
            'application' => [
                'id' => $application?->id,
                'status' => $application?->status,
                'interest' => $application?->interest,
                'resume_url' => $application?->resume_url,
                'resume_prep_url' => $application
                    ? url('/applications/'.$application->id.'/resume')
                    : null,
            ],
            'posting' => [
                'id' => $posting?->id,
                'title' => $posting?->title,
                'company' => $posting?->company,
                'url' => $posting?->url,
            ],
        ], 201);
    }
}
