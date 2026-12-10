<?php

namespace Tests\Unit;

use App\Services\ProfileLibraryMerger;
use App\Services\ProfileLibraryService;
use PHPUnit\Framework\TestCase;

class ProfileLibraryMergerTest extends TestCase
{
    public function test_normalized_duplicates_reuse_employment_and_bullets_without_merging_different_roles(): void
    {
        $empty = [
            'jobTitles' => [], 'keywords' => [], 'skills' => [], 'employment' => [],
            'bullets' => [], 'bulletKeywords' => [], 'summaries' => [],
        ];
        $existing = array_replace($empty, [
            'skills' => [['skillId' => 'existing-skill', 'skill' => 'PHP']],
            'employment' => [
                ['employerId' => 'existing-role', 'company' => 'Acme, Inc.', 'originalTitle' => 'Engineer', 'start' => '2022'],
            ],
            'bullets' => [['bulletId' => 'existing-bullet', 'employerId' => 'existing-role', 'existingBullet' => 'Built reports.']],
        ]);
        $imported = array_replace($empty, [
            'keywords' => [['id' => 'keyword-1', 'primaryKeyword' => 'Reporting']],
            'skills' => [['skillId' => 'temp-skill', 'skill' => ' php ']],
            'employment' => [
                ['employerId' => 'repeat-role', 'company' => ' ACME INC ', 'originalTitle' => 'engineer', 'start' => '2022'],
                ['employerId' => 'new-role', 'company' => 'Acme Inc', 'originalTitle' => 'Staff Engineer', 'start' => '2024'],
            ],
            'bullets' => [
                ['bulletId' => 'repeat-bullet', 'employerId' => 'repeat-role', 'existingBullet' => 'BUILT  REPORTS'],
                ['bulletId' => 'new-bullet', 'employerId' => 'new-role', 'existingBullet' => 'Built reports.'],
                ['bulletId' => 'repeated-new-bullet', 'employerId' => 'new-role', 'existingBullet' => 'Built reports!'],
            ],
            'bulletKeywords' => [
                ['bulletId' => 'repeat-bullet', 'keywordId' => 'keyword-1'],
            ],
        ]);

        $additions = (new ProfileLibraryMerger(new ProfileLibraryService))->additions($existing, $imported);

        $this->assertSame([], $additions['skills']);
        $this->assertCount(1, $additions['employment']);
        $this->assertCount(1, $additions['bullets']);
        $this->assertSame($additions['employment'][0]['employerId'], $additions['bullets'][0]['employerId']);
        $this->assertSame('existing-bullet', $additions['bulletKeywords'][0]['bulletId']);
        $this->assertSame($additions['keywords'][0]['id'], $additions['bulletKeywords'][0]['keywordId']);
    }
}
