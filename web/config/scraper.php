<?php

$defaultPython = file_exists(base_path('../scraper/.venv/bin/python'))
    ? base_path('../scraper/.venv/bin/python')
    : (file_exists(base_path('../.venv/bin/python'))
        ? base_path('../.venv/bin/python')
        : 'python3');

return [
    'python_bin' => env('SCRAPER_PYTHON_BIN', $defaultPython),

    'working_dir' => env('SCRAPER_PATH', base_path('../scraper')),

    'runs_dir' => storage_path('app/scraper-runs'),

    'timeouts' => [
        'discover_ats' => (int) env('SCRAPER_TIMEOUT_DISCOVER', 3600),
        'check_ats' => (int) env('SCRAPER_TIMEOUT_CHECK', 1800),
        'aggregate_source' => (int) env('SCRAPER_TIMEOUT_SOURCE', 600),
        'watch_common_crawl_index' => (int) env('SCRAPER_TIMEOUT_WATCH_CC', 90),
    ],


    'ats_providers' => [
        'ashby' => 'Ashby',
        'greenhouse' => 'Greenhouse',
        'lever' => 'Lever',
        'smartrecruiters' => 'SmartRecruiters',
        'workday' => 'Workday',
        'bamboohr' => 'BambooHR',
        'icims' => 'iCIMS',
        'join' => 'JOIN',
        'paylocity' => 'Paylocity',
        'talentbrew' => 'TalentBrew',
    ],

    // Providers whose boards are maintained by hand in scraper/data/{ats}.json.
    // They appear on the boards page but are skipped by weekly CDX discovery.
    'manual_providers' => ['talentbrew'],

    'sources' => [
        'ats_direct' => ['name' => 'ATS Direct', 'group' => 'api', 'requires_browser' => false, 'requires_auth' => false],
        'hnhiring' => ['name' => 'HN Who is Hiring', 'group' => 'api', 'requires_browser' => false, 'requires_auth' => false],
        'themuse' => ['name' => 'The Muse', 'group' => 'api', 'requires_browser' => false, 'requires_auth' => false, 'site_url' => 'https://www.themuse.com'],
        'workable' => ['name' => 'Workable', 'group' => 'api', 'requires_browser' => false, 'requires_auth' => false, 'site_url' => 'https://www.workable.com'],
        'hiringcafe' => ['name' => 'HiringCafe', 'group' => 'public_browser', 'requires_browser' => true, 'requires_auth' => false, 'site_url' => 'https://hiring.cafe'],
        'dynamite_jobs' => ['name' => 'Dynamite Jobs', 'group' => 'public_browser', 'requires_browser' => true, 'requires_auth' => false, 'site_url' => 'https://www.dynamitejobs.com'],
        'dailyremote' => ['name' => 'DailyRemote', 'group' => 'public_browser', 'requires_browser' => true, 'requires_auth' => false, 'site_url' => 'https://dailyremote.com'],
        'totaljobs' => ['name' => 'Totaljobs', 'group' => 'public_browser', 'requires_browser' => true, 'requires_auth' => false, 'site_url' => 'https://www.totaljobs.com'],
        'four_day_week' => ['name' => '4-Day Week Jobs', 'group' => 'public_browser', 'requires_browser' => true, 'requires_auth' => false, 'site_url' => 'https://4dayweek.io'],
        'reactjobs' => ['name' => 'React Jobs', 'group' => 'public_browser', 'requires_browser' => true, 'requires_auth' => false, 'site_url' => 'https://reactjobs.io'],
        'bebee' => ['name' => 'BeBee US', 'group' => 'public_browser', 'requires_browser' => true, 'requires_auth' => false, 'site_url' => 'https://www.bebee.com'],
        'forward_deployed' => ['name' => 'Forward Deployed Engineer Jobs', 'group' => 'public_browser', 'requires_browser' => true, 'requires_auth' => false, 'site_url' => 'https://www.forwarddeploy.com'],
        'techjobsforgood' => ['name' => 'TechJobsForGood', 'group' => 'public_browser', 'requires_browser' => true, 'requires_auth' => false, 'site_url' => 'https://techjobsforgood.com'],
        'workatastartup' => ['name' => 'WorkAtStartup', 'group' => 'public_browser', 'requires_browser' => true, 'requires_auth' => false, 'site_url' => 'https://www.workatastartup.com'],
        'wellfound' => ['name' => 'Wellfound', 'group' => 'public_browser', 'requires_browser' => true, 'requires_auth' => false, 'site_url' => 'https://wellfound.com'],
        'jobright' => ['name' => 'Jobright', 'group' => 'auth_browser', 'requires_browser' => true, 'requires_auth' => true, 'site_url' => 'https://jobright.ai'],
    ],
];
