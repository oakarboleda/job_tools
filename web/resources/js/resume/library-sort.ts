import type { EmploymentRow, SkillRow } from './library-types';

const CURRENT = /^(present|current|now|today)$/i;
const YEAR = /\b((?:19|20)\d{2})\b/;

/** Rank free-form resume dates; higher means more recent. Empty/unknown ranks as 0. */
export function dateRank(value: string): number {
    const trimmed = value.trim();
    if (!trimmed) return 0;
    if (CURRENT.test(trimmed)) return Number.MAX_SAFE_INTEGER;

    // Bare years must not use Date.parse — browsers may treat "2024" as a time-of-day.
    if (/^(?:19|20)\d{2}$/.test(trimmed)) {
        return Date.UTC(Number(trimmed), 0, 1);
    }

    const parsed = Date.parse(trimmed);
    if (!Number.isNaN(parsed)) return parsed;

    const year = trimmed.match(YEAR)?.[1];
    if (year) return Date.UTC(Number(year), 0, 1);

    return 0;
}

/** Newest end date first, then newest start; current/"Present" roles lead. */
export function sortEmploymentByDate<Row extends Pick<EmploymentRow, 'start' | 'end' | 'employerId'>>(
    rows: readonly Row[],
): Row[] {
    return [...rows].sort((left, right) => {
        const end = dateRank(right.end) - dateRank(left.end);
        if (end !== 0) return end;
        const start = dateRank(right.start) - dateRank(left.start);
        if (start !== 0) return start;
        return left.employerId.localeCompare(right.employerId);
    });
}

/** Most recently used skills first. */
export function sortSkillsByDate<Row extends Pick<SkillRow, 'lastUsed' | 'skill' | 'skillId'>>(
    rows: readonly Row[],
): Row[] {
    return [...rows].sort((left, right) => {
        const used = dateRank(right.lastUsed) - dateRank(left.lastUsed);
        if (used !== 0) return used;
        const skill = left.skill.localeCompare(right.skill);
        if (skill !== 0) return skill;
        return left.skillId.localeCompare(right.skillId);
    });
}
