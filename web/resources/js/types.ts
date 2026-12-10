export type AuthUser = {
    id: number;
    name: string;
    email: string;
    is_admin?: boolean;
};

export type SharedProps = {
    name: string;
    auth: {
        user: AuthUser | null;
        can?: {
            viewHorizon?: boolean;
            startFirstAtsScrape?: boolean;
        };
    };
    flash: { success: string | null; extension_token?: string | null };
};

export type FirstScrapeProgress = {
    total: number;
    completed: number;
    running: number;
    queued: number;
    failed: number;
    percent: number;
    done: boolean;
    jobs_found: number;
};

export type Option = {
    value: string;
    label: string;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type JobFilters = {
    search: string;
    source: string;
    work_arrangement: string;
    recency: string;
    sort: string;
    hide_dismissed: boolean;
    hide_applied: boolean;
};

export type JobSummary = {
    id: number;
    title: string;
    company: string;
    location: string | null;
    work_arrangement: string | null;
    source: string;
    compensation: string | null;
    url: string;
    tags: string | null;
    apply_domain: string | null;
    posted_at: string | null;
    first_seen_at: string | null;
};

export type JobDetail = JobSummary & {
    description: string | null;
};

export type JobStats = {
    active_jobs: number;
    remote_jobs: number;
    tracked_jobs: number;
    active_boards: number;
};

export type ApplicationStatus = 'saved' | 'applied' | 'interviewing' | 'offer' | 'rejected' | 'dismissed';

export type TrackerColumn = {
    id: number;
    name: string;
    position: number;
};

export type Application = {
    id: number;
    status: ApplicationStatus | string;
    interest?: string | null;
    notes: string | null;
    resume_version?: string | null;
    resume_url?: string | null;
    applied_at: string | null;
    cells?: Record<string, string | null>;
    job: {
        id: number;
        title: string;
        company: string;
        location: string | null;
        source: string;
        url: string;
    };
};

export type Board = {
    id: number;
    ats: string;
    slug: string;
    board_url: string | null;
    open_jobs: number;
    is_active: boolean;
    last_checked_at: string | null;
};

export type BoardSummary = {
    total_boards: number;
    active_boards: number;
    total_open: number;
};

export type BoardFilters = {
    search: string;
    ats: string;
    active_filter: string;
};

export type RunSummary = {
    id: number;
    type: string;
    target: string | null;
    status: string;
    triggered_by: string | null;
    items_scanned: number | null;
    jobs_found: number | null;
    jobs_created: number | null;
    duration_seconds: number | null;
    created_ago: string | null;
    error_message: string | null;
};

export type RunDetail = RunSummary & {
    output_log: string | null;
};

export type SourceOption = {
    key: string;
    name: string;
};

export type SourceGroupKey = 'api' | 'public_browser' | 'auth_browser';

export type SettingsForm = {
    location_code: string;
    work_arrangements: string[];
    remote_only?: boolean;
    usa_only?: boolean;
    preferred_state?: string | null;
    max_post_age_days: number;
    max_workers: number;
    search_keywords: string[];
    title_include_keywords: string[];
    title_exclude_keywords: string[];
    enabled_sources: string[];
};
