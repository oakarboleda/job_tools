<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Str;

class ProfileLibraryMerger
{
    public function __construct(private ProfileLibraryService $libraries) {}

    /** Call inside a transaction holding the user's row lock. */
    public function merge(User $user, array $imported): void
    {
        $existing = $this->libraries->load($user);
        $this->libraries->persist($user, $this->additions($existing, $imported), replace: false);
    }

    public function additions(array $existing, array $imported): array
    {
        $additions = [];
        $ids = [];
        foreach (ProfileLibrarySchema::SECTIONS as $section => $definition) {
            $keyField = $definition['fields'][0];
            $idField = $definition['id'];
            $seen = [];
            foreach ($existing[$section] as $row) {
                $seen[$this->dedupeKey($section, $row, $keyField)] = $idField === null ? true : $row[$idField];
            }

            $additions[$section] = [];
            foreach ($imported[$section] as $row) {
                foreach ($definition['references'] as $field => [, $parent]) {
                    $row[$field] = $ids[$parent][$row[$field]];
                }
                $key = $this->dedupeKey($section, $row, $keyField);
                $isNew = ! isset($seen[$key]);
                if ($idField !== null) {
                    $clientId = $row[$idField];
                    $row[$idField] = $seen[$key] ?? (string) Str::ulid();
                    $ids[$section][$clientId] = $row[$idField];
                }
                if ($isNew) {
                    $seen[$key] = $idField === null ? true : $row[$idField];
                    $additions[$section][] = $this->approve($section, $row);
                }
            }
        }

        return $additions;
    }

    private function dedupeKey(string $section, array $row, string $keyField): string
    {
        return match ($section) {
            'bulletKeywords' => $row['bulletId'].'/'.$row['keywordId'],
            'bullets' => $row['employerId'].'/'.$this->normalized($row[$keyField]),
            'employment' => json_encode(array_map(
                fn (string $field): string => $this->normalized($row[$field]),
                ['company', 'originalTitle', 'start'],
            ), JSON_THROW_ON_ERROR),
            default => $this->normalized($row[$keyField]),
        };
    }

    private function normalized(string $text): string
    {
        $text = \Normalizer::normalize($text, \Normalizer::FORM_KC) ?: $text;

        return trim(preg_replace('/[^\p{L}\p{N}+#.]+/u', ' ', mb_convert_case($text, MB_CASE_FOLD, 'UTF-8')), ' .');
    }

    private function approve(string $section, array $row): array
    {
        return match ($section) {
            'jobTitles' => array_replace($row, ['approved' => 'yes']),
            'skills' => array_replace($row, ['verified' => 'yes', 'source' => 'Resume import']),
            'bulletKeywords' => array_replace($row, ['mappingStatus' => 'approved', 'source' => 'Resume import']),
            default => array_replace($row, ['status' => 'approved', 'source' => 'Resume import']),
        };
    }
}
