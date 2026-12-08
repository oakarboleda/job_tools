<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ExtensionImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ImportController extends Controller
{
    public function __construct(private ExtensionImportService $imports) {}

    public function preview(Request $request): JsonResponse
    {
        $payload = $this->validatedPayload($request);

        return response()->json($this->imports->preview($request->user(), $payload));
    }

    public function store(Request $request): JsonResponse
    {
        $payload = $this->validatedPayload($request);

        return response()->json($this->imports->commit($request->user(), $payload), 201);
    }

    /**
     * @return array{jobs?: array<int, array<string, mixed>>, applicant?: array<string, mixed>, resumeLibrary?: array<string, mixed>}
     */
    private function validatedPayload(Request $request): array
    {
        return $request->validate([
            'jobs' => ['nullable', 'array', 'max:500'],
            'jobs.*.id' => ['required_with:jobs', 'string', 'max:64'],
            'jobs.*.url' => ['required_with:jobs', 'url', 'max:2000'],
            'jobs.*.company' => ['required_with:jobs', 'string', 'max:255'],
            'jobs.*.role' => ['required_with:jobs', 'string', 'max:500'],
            'jobs.*.industry' => ['nullable', 'string', 'max:255'],
            'jobs.*.location' => ['nullable', 'string', 'max:500'],
            'jobs.*.status' => ['nullable', 'string', 'max:32'],
            'jobs.*.interest' => ['nullable', 'string', 'max:32'],
            'jobs.*.requiredQualifications' => ['nullable', 'string'],
            'jobs.*.preferredQualifications' => ['nullable', 'string'],
            'jobs.*.jobDescription' => ['nullable', 'string'],
            'jobs.*.resumeVersion' => ['nullable', 'string', 'max:64'],
            'jobs.*.resumeUrl' => ['nullable', 'string', 'max:2000'],
            'jobs.*.notes' => ['nullable', 'string'],
            'applicant' => ['nullable', 'array'],
            'resumeLibrary' => ['nullable', 'array'],
        ]);
    }
}
