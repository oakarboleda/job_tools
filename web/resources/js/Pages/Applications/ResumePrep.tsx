import { Link, router } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import BulletScore from '../../Components/BulletScore';
import ResumeHistory, { type SavedResume } from '../../Components/ResumeHistory';
import { cardClass, primaryButtonClass, secondaryButtonClass, selectClass } from '../../Components/styles';
import AppLayout from '../../Layouts/AppLayout';
import { isApproved, isHidden } from '../../resume/approval';
import type { ContentLibrary } from '../../resume/library-types';
import { sortEmploymentByDate } from '../../resume/library-sort';
import { buildJdTermIndex, rankJobTitles, scoreBullet, type RankedBullet } from '../../resume/match';
import { createGenerationId } from '../../resume/versioning';

const ALWAYS_SELECTED_BULLETS = 3;

type Props = {
    application: {
        id: number;
        required_qualifications: string | null;
        preferred_qualifications: string | null;
        job_description_snapshot: string | null;
        job: { title: string; company: string; description: string | null };
    };
    profileLibrary: ContentLibrary;
    documents: SavedResume[];
};

export default function ResumePrep({ application, profileLibrary, documents }: Props) {
    const [selectedIds, setSelectedIds] = useState<string[]>([]);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [saved, setSaved] = useState(false);
    const [generationId, setGenerationId] = useState<string | null>(null);
    const rankedTitles = useMemo(() => {
        const description = application.job_description_snapshot || application.job.description || '';
        const required = application.required_qualifications || description;
        const preferred = application.preferred_qualifications || '';

        return rankJobTitles(profileLibrary, application.job.title, required, preferred, description);
    }, [application, profileLibrary]);
    const [titleId, setTitleId] = useState(rankedTitles[0]?.title.id ?? '');
    const ranked = useMemo(() => {
        const description = application.job_description_snapshot || application.job.description || '';
        const required = application.required_qualifications || description;
        const preferred = application.preferred_qualifications || '';
        const index = buildJdTermIndex(required, preferred, description, profileLibrary.keywords);

        const hiddenEmployers = new Set(
            profileLibrary.employment.filter((role) => isHidden(role.status)).map((role) => role.employerId),
        );

        return profileLibrary.bullets
            .filter((bullet) => isApproved(bullet.status) && !isHidden(bullet.status) && !hiddenEmployers.has(bullet.employerId))
            .map((bullet) => scoreBullet(bullet, required, preferred, description, profileLibrary.bulletKeywords, profileLibrary.keywords, index))
            .sort((left, right) => right.score - left.score);
    }, [application, profileLibrary]);
    const highestScore = ranked[0]?.score ?? 0;
    const lockedIds = useMemo(
        () => ranked.slice(0, ALWAYS_SELECTED_BULLETS).map(({ bullet }) => bullet.bulletId),
        [ranked],
    );
    const selectedTitle = rankedTitles.find((row) => row.title.id === titleId)?.title
        ?? rankedTitles[0]?.title;
    const visibleEmployment = sortEmploymentByDate(
        profileLibrary.employment.filter((role) => !isHidden(role.status)),
    );
    const rankedByEmployment = new Map<string, RankedBullet[]>();
    for (const candidate of ranked) {
        const employerId = candidate.bullet.employerId;
        const candidates = rankedByEmployment.get(employerId) ?? [];
        candidates.push(candidate);
        rankedByEmployment.set(employerId, candidates);
    }
    const selected = ranked.filter(({ bullet }) => selectedIds.includes(bullet.bulletId));

    useEffect(() => {
        if (lockedIds.length === 0) {
            return;
        }
        setSelectedIds((ids) => {
            const missing = lockedIds.filter((id) => !ids.includes(id));
            return missing.length === 0 ? ids : [...lockedIds, ...ids.filter((id) => !lockedIds.includes(id))];
        });
    }, [lockedIds]);

    function toggle(id: string) {
        if (lockedIds.includes(id)) {
            return;
        }
        setSelectedIds((ids) => ids.includes(id) ? ids.filter((value) => value !== id) : [...ids, id]);
        setGenerationId(null);
        setSaved(false);
    }

    async function save() {
        if (busy || visibleEmployment.length === 0) return;

        const id = generationId ?? createGenerationId();
        setGenerationId(id);
        setBusy(true);
        setError('');
        setSaved(false);
        try {
            const response = await fetch(`/applications/${application.id}/resume/profile`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
                },
                body: JSON.stringify({
                    generationId: id,
                    titleId: selectedTitle?.id ?? null,
                    bullets: selected.map(({ bullet, score }) => ({ id: bullet.bulletId, score })),
                }),
            });
            if (!response.ok) {
                const payload = await response.json();
                const messages = payload.errors
                    ? Object.values(payload.errors as Record<string, string[]>).flat().join(' ')
                    : null;
                throw new Error(messages || payload.message || 'Could not save the résumé.');
            }

            router.reload({ only: ['documents'] });
            setSaved(true);
            setGenerationId(null);
            setSelectedIds(lockedIds);
        } catch (failure) {
            setError(failure instanceof Error ? failure.message : 'Could not save the résumé.');
        } finally {
            setBusy(false);
        }
    }

    return (
        <AppLayout title="Prepare résumé">
            <header className="mb-6 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-xl font-semibold text-slate-900">Prepare résumé</h1>
                    <p className="text-sm text-slate-600">{application.job.title} at {application.job.company}</p>
                </div>
                <Link href={`/applications/${application.id}/cover-letter`} className={secondaryButtonClass}>Cover letter</Link>
            </header>
            <div className="space-y-5">
                {(application.required_qualifications || application.preferred_qualifications) && (
                    <details className={`${cardClass} p-5 text-sm`}>
                        <summary className="cursor-pointer font-medium text-slate-900">Job qualifications</summary>
                        {application.required_qualifications && (
                            <div className="mt-3"><h2 className="font-semibold">Required</h2><p className="whitespace-pre-wrap">{application.required_qualifications}</p></div>
                        )}
                        {application.preferred_qualifications && (
                            <div className="mt-3"><h2 className="font-semibold">Preferred</h2><p className="whitespace-pre-wrap">{application.preferred_qualifications}</p></div>
                        )}
                    </details>
                )}
                <section className={`${cardClass} space-y-4 p-5`}>
                    <h2 className="font-semibold text-slate-900">Résumé headline</h2>
                    {rankedTitles.length === 0 ? (
                        <p className="text-sm text-slate-600">
                            <Link className="text-indigo-700 underline" href="/profile">Add approved job titles in Profile</Link>{' '}
                            — the résumé headline comes from your library, not the posting title.
                        </p>
                    ) : (
                        <>
                            <p className="text-sm text-slate-600">
                                Best match from your profile library is selected by default.
                            </p>
                            <select
                                className={selectClass}
                                value={selectedTitle?.id ?? ''}
                                disabled={busy}
                                onChange={(e) => {
                                    setTitleId(e.target.value);
                                    setGenerationId(null);
                                    setSaved(false);
                                }}
                                aria-label="Résumé headline title"
                            >
                                {rankedTitles.map(({ title, score }) => (
                                    <option key={title.id} value={title.id}>
                                        {title.jobTitle}{score > 0 ? ` (score ${Math.round(score)})` : ''}
                                    </option>
                                ))}
                            </select>
                        </>
                    )}
                </section>

                <section className={`${cardClass} space-y-4 p-5`}>
                    <h2 className="font-semibold text-slate-900">Employment and experience bullets</h2>
                    {visibleEmployment.length === 0 ? (
                        <p className="text-sm text-slate-600">
                            <Link className="text-indigo-700 underline" href="/profile">Add employment in Profile</Link> to start.
                        </p>
                    ) : (
                        <>
                            <p className="text-sm text-slate-600">
                                Visible employment entries will be included. The top {ALWAYS_SELECTED_BULLETS} scoring
                                bullets stay selected; choose any extra bullets under each role.
                            </p>
                            {visibleEmployment.map((role) => {
                                const candidates = rankedByEmployment.get(role.employerId) ?? [];
                                const dates = [role.start, role.end].filter(Boolean).join(' – ');
                                return (
                                    <fieldset key={role.employerId} disabled={busy} className="rounded-lg border border-slate-200 px-4 pb-2">
                                        <legend className="px-1 text-sm font-semibold text-slate-900">
                                            {[role.company, role.originalTitle].filter(Boolean).join(' · ')}
                                        </legend>
                                        {dates && <p className="mt-1 text-sm text-slate-500">{dates}</p>}
                                        {candidates.length === 0 ? (
                                            <p className="py-2 text-sm text-slate-600">No approved bullets for this role.</p>
                                        ) : (
                                            <div className="divide-y divide-slate-100">
                                                {candidates.map(({ bullet, score }) => {
                                                    const locked = lockedIds.includes(bullet.bulletId);
                                                    return (
                                                        <label key={bullet.bulletId} className={`flex items-start gap-3 py-2 text-sm ${locked ? '' : 'cursor-pointer'}`}>
                                                            <input
                                                                className="mt-1"
                                                                type="checkbox"
                                                                checked={selectedIds.includes(bullet.bulletId)}
                                                                disabled={locked}
                                                                onChange={() => toggle(bullet.bulletId)}
                                                                title={locked ? 'Top-scoring bullet — always selected' : undefined}
                                                            />
                                                            <span className="min-w-0 flex-1 text-slate-900">{bullet.existingBullet}</span>
                                                            <BulletScore score={score} max={highestScore} />
                                                        </label>
                                                    );
                                                })}
                                            </div>
                                        )}
                                    </fieldset>
                                );
                            })}
                        </>
                    )}
                    <button
                        type="button"
                        className={primaryButtonClass}
                        onClick={() => void save()}
                        disabled={busy || visibleEmployment.length === 0 || rankedTitles.length === 0}
                    >
                        {busy ? 'Saving…' : `Save résumé to Profile (${selected.length} selected)`}
                    </button>
                    {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
                    {saved && <p role="status" className="text-sm text-green-700">Résumé saved to Profile.</p>}
                </section>
                <ResumeHistory documents={documents} />
            </div>
        </AppLayout>
    );
}
