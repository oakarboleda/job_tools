<?php

namespace App\Services;

use Carbon\Carbon;
use Throwable;

class ProfileLibrarySorter
{
    public function sort(array $library): array
    {
        if (isset($library['employment']) && is_array($library['employment'])) {
            $library['employment'] = $this->sortEmployment($library['employment']);
        }

        if (isset($library['skills']) && is_array($library['skills'])) {
            $library['skills'] = $this->sortSkills($library['skills']);
        }

        return $library;
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return list<array<string, string>>
     */
    public function sortEmployment(array $rows): array
    {
        usort($rows, function (array $left, array $right): int {
            return [$this->dateRank($right['end'] ?? ''), $this->dateRank($right['start'] ?? ''), $left['employerId'] ?? '']
                <=> [$this->dateRank($left['end'] ?? ''), $this->dateRank($left['start'] ?? ''), $right['employerId'] ?? ''];
        });

        return array_values($rows);
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return list<array<string, string>>
     */
    public function sortSkills(array $rows): array
    {
        usort($rows, function (array $left, array $right): int {
            return [$this->dateRank($right['lastUsed'] ?? ''), $left['skill'] ?? '', $left['skillId'] ?? '']
                <=> [$this->dateRank($left['lastUsed'] ?? ''), $right['skill'] ?? '', $right['skillId'] ?? ''];
        });

        return array_values($rows);
    }

    public function dateRank(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }

        if (preg_match('/^(present|current|now|today)$/i', $value) === 1) {
            return PHP_INT_MAX;
        }

        // Bare years must not go through Carbon::parse — "2024" is read as 20:24 today.
        if (preg_match('/^(?:19|20)\d{2}$/', $value) === 1) {
            return Carbon::createFromDate((int) $value, 1, 1)->startOfDay()->getTimestamp();
        }

        try {
            return Carbon::parse($value)->startOfDay()->getTimestamp();
        } catch (Throwable) {
            if (preg_match('/\b((?:19|20)\d{2})\b/', $value, $matches) === 1) {
                return Carbon::createFromDate((int) $matches[1], 1, 1)->startOfDay()->getTimestamp();
            }

            return 0;
        }
    }
}
