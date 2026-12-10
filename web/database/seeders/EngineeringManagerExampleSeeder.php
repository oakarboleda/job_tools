<?php

namespace Database\Seeders;

use App\Models\ApplicantProfile;
use App\Models\ProfileEmployment;
use App\Models\ScraperSetting;
use App\Models\User;
use Illuminate\Database\Seeder;

class EngineeringManagerExampleSeeder extends Seeder
{
    public const EMAIL = 'manager@example.com';

    public function run(): void
    {
        $user = User::query()->updateOrCreate(
            ['email' => self::EMAIL],
            [
                'name' => 'Alex Morgan',
                'password' => 'roswell',
                'is_admin' => false,
            ]
        );

        $this->resetLibrary($user);
        $this->seedScraperSettings($user);
        $this->seedApplicantProfile($user);
        $this->seedLibrary($user);
    }

    private function resetLibrary(User $user): void
    {
        // Employments cascade to bullets (and bullet keywords).
        $user->profileEmployments()->delete();
        $user->profileKeywords()->delete();
        $user->profileSkills()->delete();
        $user->profileJobTitles()->delete();
        $user->profileSummaries()->delete();
    }

    private function seedScraperSettings(User $user): void
    {
        $include = [
            'engineering manager',
            'software engineering manager',
            'engineering lead',
            'manager of engineering',
            'head of engineering',
        ];
        $exclude = [
            'intern',
            'internship',
            'staff engineer',
            'principal engineer',
            'sales',
            'recruiter',
        ];
        $search = [
            'engineering manager',
            'software engineering manager',
            'engineering lead',
        ];

        ScraperSetting::forUser($user)->update([
            'usa_only' => true,
            'preferred_state' => null,
            'remote_only' => true,
            'work_arrangements' => ['Remote', 'Hybrid'],
            'search_keywords' => $search,
            'title_include_keywords' => $include,
            'title_exclude_keywords' => $exclude,
            'title_include_regex' => ScraperSetting::keywordsToRegex($include),
            'title_exclude_regex' => ScraperSetting::keywordsToRegex($exclude) ?? '(?!)',
            'max_post_age_days' => 7,
            'max_workers' => 20,
        ]);
    }

    private function seedApplicantProfile(User $user): void
    {
        ApplicantProfile::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'first_name' => 'Alex',
                'last_name' => 'Morgan',
                'email' => self::EMAIL,
                'phone' => '415-555-0142',
                'city' => 'San Francisco',
                'state' => 'CA',
                'postal_code' => '94107',
                'country' => 'United States',
                'linkedin' => 'https://www.linkedin.com/in/alex-morgan-em-example',
                'github' => 'https://github.com/alex-morgan-example',
                'website' => null,
            ]
        );
    }

    private function seedLibrary(User $user): void
    {
        $user->profileSummaries()->create([
            'summary' => 'Engineering manager with 8 years of software experience, including 3 years leading '
                .'cross-functional product teams. Focused on delivery quality, mentoring, and scalable platform systems.',
            'focus' => 'Engineering management',
            'status' => 'approved',
            'source' => 'seed',
            'review_notes' => '',
        ]);

        foreach ([
            ['job_title' => 'Engineering Manager', 'evidence' => 'Current role leading platform eng'],
            ['job_title' => 'Software Engineering Manager', 'evidence' => 'Alternate title used in postings'],
            ['job_title' => 'Senior Software Engineer', 'evidence' => 'Prior IC role'],
        ] as $title) {
            $user->profileJobTitles()->create([
                'job_title' => $title['job_title'],
                'approved' => 'yes',
                'evidence' => $title['evidence'],
                'review_notes' => '',
            ]);
        }

        foreach ([
            ['skill' => 'Engineering management', 'category' => 'Leadership'],
            ['skill' => 'People leadership', 'category' => 'Leadership'],
            ['skill' => 'Roadmap planning', 'category' => 'Leadership'],
            ['skill' => 'TypeScript', 'category' => 'Languages'],
            ['skill' => 'Python', 'category' => 'Languages'],
            ['skill' => 'PostgreSQL', 'category' => 'Data'],
            ['skill' => 'AWS', 'category' => 'Cloud'],
            ['skill' => 'CI/CD', 'category' => 'DevOps'],
        ] as $skill) {
            $user->profileSkills()->create([
                'skill' => $skill['skill'],
                'category' => $skill['category'],
                'last_used' => '2026',
                'verified' => 'yes',
                'source' => 'seed',
                'review_notes' => '',
            ]);
        }

        foreach ([
            ['primary_keyword' => 'engineering manager', 'category' => 'Role'],
            ['primary_keyword' => 'team leadership', 'category' => 'Leadership'],
            ['primary_keyword' => 'mentorship', 'category' => 'Leadership'],
            ['primary_keyword' => 'delivery', 'category' => 'Execution'],
            ['primary_keyword' => 'platform', 'category' => 'Domain'],
        ] as $keyword) {
            $user->profileKeywords()->create([
                'primary_keyword' => $keyword['primary_keyword'],
                'alternate_terminology' => '',
                'category' => $keyword['category'],
                'status' => 'approved',
                'source' => 'seed',
            ]);
        }

        // ~8 years total experience across three roles.
        $early = $user->profileEmployments()->create([
            'company' => 'Northwind Labs',
            'original_title' => 'Software Engineer',
            'start' => '2018-06',
            'end' => '2021-03',
            'location' => 'San Francisco, CA',
            'employment_type' => 'Full-time',
            'source' => 'seed',
            'status' => 'approved',
            'documentation' => '',
            'review_notes' => '',
        ]);

        $mid = $user->profileEmployments()->create([
            'company' => 'Brightline Systems',
            'original_title' => 'Senior Software Engineer',
            'start' => '2021-03',
            'end' => '2023-08',
            'location' => 'Remote - US',
            'employment_type' => 'Full-time',
            'source' => 'seed',
            'status' => 'approved',
            'documentation' => '',
            'review_notes' => '',
        ]);

        $current = $user->profileEmployments()->create([
            'company' => 'Harbor Analytics',
            'original_title' => 'Engineering Manager',
            'start' => '2023-08',
            'end' => 'Present',
            'location' => 'Remote - US',
            'employment_type' => 'Full-time',
            'source' => 'seed',
            'status' => 'approved',
            'documentation' => '',
            'review_notes' => '',
        ]);

        $this->addBullets($user, $early, [
            'Shipped customer-facing APIs used by 40+ enterprise accounts.',
            'Reduced p95 API latency by 35% through query and cache improvements.',
            'Partnered with design to launch a self-serve onboarding flow that cut setup time by 2 days.',
        ]);

        $this->addBullets($user, $mid, [
            'Led design of a multi-tenant billing platform serving $12M ARR.',
            'Mentored 4 engineers; two promoted to senior within 18 months.',
            'Owned incident response for payments; MTTR dropped from 90 to 25 minutes.',
        ]);

        $this->addBullets($user, $current, [
            'Manage a team of 8 platform engineers across backend and infrastructure.',
            'Set quarterly roadmap with Product; delivered 3 major launches on schedule.',
            'Hired 5 engineers and built a leveling rubric that standardized promotions.',
            'Introduced engineering OKRs and weekly delivery reviews, improving predictable ship cadence.',
        ]);
    }

    /**
     * @param  list<string>  $bullets
     */
    private function addBullets(User $user, ProfileEmployment $employment, array $bullets): void
    {
        foreach ($bullets as $text) {
            $user->profileBullets()->create([
                'employment_id' => $employment->id,
                'existing_bullet' => $text,
                'status' => 'approved',
                'metrics_outcomes' => '',
                'source' => 'seed',
                'source_location' => '',
                'documentation' => '',
                'review_notes' => '',
            ]);
        }
    }
}
