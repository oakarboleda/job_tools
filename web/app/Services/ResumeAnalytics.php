<?php

namespace App\Services;

use App\Models\JobApplication;
use App\Models\User;
use Carbon\CarbonImmutable;

class ResumeAnalytics
{
    public function summarize(User $user, array $documents): array
    {
        $timezone = 'America/Chicago';
        $start = now($timezone)->toImmutable()->startOfDay()->subDays(13);
        $days = [];
        for ($offset = 0; $offset < 14; $offset++) {
            $days[$start->addDays($offset)->toDateString()] = [
                'generated' => 0,
                'applied' => 0,
                'completed' => 0,
                'failed' => 0,
                'processing' => 0,
            ];
        }

        $positions = [];
        $points = 0;
        $bulletCount = 0;
        $generated = 0;
        foreach ($documents as $document) {
            $date = CarbonImmutable::parse($document['createdAt'])->setTimezone($timezone)->toDateString();
            if (! isset($days[$date])) {
                continue;
            }

            $days[$date]['generated']++;
            $generated++;
            $positions[$document['positionId']] = true;
            $bulletCount += count($document['bullets']);
            $points += array_sum(array_column($document['bullets'], 'score'));
        }

        $imports = $user->profileResumeImports()
            ->whereIn('status', ['completed', 'failed', 'processing'])
            ->where('created_at', '>=', $start->utc())
            ->where('created_at', '<', $start->addDays(14)->utc())
            ->get(['created_at', 'status']);
        foreach ($imports as $import) {
            $date = $import->created_at->copy()->setTimezone($timezone)->toDateString();
            $days[$date][$import->status]++;
        }

        $applications = $user->jobApplications()
            ->where('applied_at', '>=', $start->utc())
            ->where('applied_at', '<', $start->addDays(14)->utc())
            ->get(['applied_at']);
        foreach ($applications as $application) {
            $date = $application->applied_at->copy()->setTimezone($timezone)->toDateString();
            $days[$date]['applied']++;
        }

        $daily = [];
        foreach ($days as $date => $counts) {
            $daily[] = ['date' => $date, ...$counts];
        }

        $countsByStatus = $user->jobApplications()
            ->select('status')->selectRaw('count(*) as total')
            ->groupBy('status')->pluck('total', 'status');
        $pipeline = [];
        foreach (JobApplication::STATUSES as $status => $label) {
            $pipeline[] = ['status' => $status, 'label' => $label, 'count' => (int) ($countsByStatus[$status] ?? 0)];
        }

        return [
            'pipeline' => $pipeline,
            'generated' => $generated,
            'positions' => count($positions),
            'selectedBullets' => $bulletCount,
            'averageBulletScore' => $bulletCount > 0 ? round($points / $bulletCount, 2) : null,
            'daily' => $daily,
        ];
    }
}
