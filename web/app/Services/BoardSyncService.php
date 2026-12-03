<?php

namespace App\Services;

use App\Models\AtsBoard;
use Carbon\Carbon;

class BoardSyncService
{
    /**
     * Upsert a list of discovered ATS board records into ats_boards.
     *
     * @param  array<int, array<string, mixed>>  $boards
     * @return array{total: int, created: int}
     */
    public function syncBoards(array $boards, ?string $defaultAts = null, ?Carbon $discoveredAt = null): array
    {
        $now = $discoveredAt ?? now();
        $rows = [];
        $keys = [];

        foreach ($boards as $board) {
            if (! is_array($board)) {
                continue;
            }
            $ats = strtolower(trim((string) ($board['ats'] ?? $defaultAts ?? '')));
            $slug = trim((string) ($board['slug'] ?? ''));
            if ($ats === '' || $slug === '') {
                continue;
            }

            $uniqueKey = $ats.'::'.$slug;
            if (isset($keys[$uniqueKey])) {
                continue;
            }
            $keys[$uniqueKey] = [$ats, $slug];

            $rows[] = [
                'ats' => $ats,
                'slug' => $slug,
                'board_url' => $this->truncate((string) ($board['board_url'] ?? ''), 1024),
                'api_url' => $this->truncate((string) ($board['api_url'] ?? ''), 1024),
                'open_jobs' => max(0, (int) ($board['open_jobs'] ?? $board['open_jobs_listed'] ?? 0)),
                'last_discovered_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows === []) {
            return ['total' => 0, 'created' => 0];
        }

        $beforeCount = AtsBoard::query()->count();

        foreach (array_chunk($rows, 500) as $chunk) {
            AtsBoard::query()->upsert(
                $chunk,
                ['ats', 'slug'],
                ['board_url', 'api_url', 'open_jobs', 'last_discovered_at', 'updated_at']
            );
        }

        $afterCount = AtsBoard::query()->count();

        return [
            'total' => count($rows),
            'created' => max(0, $afterCount - $beforeCount),
        ];
    }

    private function truncate(string $value, int $max): ?string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        return mb_substr($trimmed, 0, $max);
    }
}
