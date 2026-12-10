<?php

namespace Tests\Unit;

use App\Services\ProfileLibrarySorter;
use PHPUnit\Framework\TestCase;

class ProfileLibrarySorterTest extends TestCase
{
    public function test_employment_orders_newest_and_current_roles_first(): void
    {
        $sorted = (new ProfileLibrarySorter)->sortEmployment([
            ['employerId' => 'old', 'company' => 'Old Co', 'start' => '2018', 'end' => '2020'],
            ['employerId' => 'current', 'company' => 'Now Co', 'start' => '2024', 'end' => 'Present'],
            ['employerId' => 'mid', 'company' => 'Mid Co', 'start' => 'Jan 2021', 'end' => '2023'],
            ['employerId' => 'blank', 'company' => 'Blank Co', 'start' => '', 'end' => ''],
        ]);

        $this->assertSame(['current', 'mid', 'old', 'blank'], array_column($sorted, 'employerId'));
    }

    public function test_skills_order_by_last_used_then_name(): void
    {
        $sorted = (new ProfileLibrarySorter)->sortSkills([
            ['skillId' => 'b', 'skill' => 'PHP', 'lastUsed' => '2022'],
            ['skillId' => 'a', 'skill' => 'React', 'lastUsed' => '2024'],
            ['skillId' => 'c', 'skill' => 'CSS', 'lastUsed' => ''],
            ['skillId' => 'd', 'skill' => 'Alpine', 'lastUsed' => '2022'],
        ]);

        $this->assertSame(['a', 'd', 'b', 'c'], array_column($sorted, 'skillId'));
    }

    public function test_library_sort_reorders_employment_and_skills_sections(): void
    {
        $library = (new ProfileLibrarySorter)->sort([
            'employment' => [
                ['employerId' => 'older', 'start' => '2019', 'end' => '2020'],
                ['employerId' => 'newer', 'start' => '2023', 'end' => '2024'],
            ],
            'skills' => [
                ['skillId' => 'old-skill', 'skill' => 'Java', 'lastUsed' => '2018'],
                ['skillId' => 'new-skill', 'skill' => 'Go', 'lastUsed' => '2025'],
            ],
        ]);

        $this->assertSame(['newer', 'older'], array_column($library['employment'], 'employerId'));
        $this->assertSame(['new-skill', 'old-skill'], array_column($library['skills'], 'skillId'));
    }
}
