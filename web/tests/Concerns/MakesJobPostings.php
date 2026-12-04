<?php

namespace Tests\Concerns;

use App\Models\JobPosting;
use Illuminate\Support\Str;

trait MakesJobPostings
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeJob(array $overrides = []): JobPosting
    {
        $url = $overrides['url'] ?? 'https://boards.example.com/jobs/'.Str::random(10);

        return JobPosting::create(array_merge([
            'source' => 'greenhouse',
            'ats' => 'greenhouse',
            'title' => 'Software Engineer',
            'company' => 'Acme',
            'url' => $url,
            'url_hash' => JobPosting::hashUrl($url),
            'location' => 'Remote - US',
            'work_arrangement' => 'Remote',
            'description' => 'Build reliable systems.',
            'posted_at' => now()->subHours(2),
            'first_seen_at' => now()->subHours(2),
            'last_seen_at' => now(),
            'is_active' => true,
        ], $overrides));
    }
}
