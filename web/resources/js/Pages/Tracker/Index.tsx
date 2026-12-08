import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime } from '../../Components/format';
import { cardClass, dangerButtonClass, primaryButtonClass, secondaryButtonClass, selectClass } from '../../Components/styles';
import AppLayout from '../../Layouts/AppLayout';
import type { Application } from '../../types';

type Props = {
    statusFilter: string;
    counts: Record<string, number>;
    statuses: Record<string, string>;
    applications: Application[];
};

export default function Index({ statusFilter, counts, statuses, applications }: Props) {
    const [editingId, setEditingId] = useState<number | null>(null);
    const [draft, setDraft] = useState('');

    const total = Object.entries(counts)
        .filter(([status]) => status !== 'dismissed')
        .reduce((sum, [, count]) => sum + count, 0);

    const startEditing = (application: Application) => {
        setEditingId(application.id);
        setDraft(application.notes ?? '');
    };

    const saveNotes = (applicationId: number) => {
        router.patch(
            `/tracker/${applicationId}/notes`,
            { notes: draft },
            {
                preserveScroll: true,
                onSuccess: () => setEditingId(null),
            },
        );
    };

    const changeStatus = (applicationId: number, status: string) => {
        router.patch(`/tracker/${applicationId}/status`, { status }, { preserveScroll: true });
    };

    const removeApplication = (applicationId: number) => {
        if (!window.confirm('Remove this job from your tracker?')) {
            return;
        }

        router.delete(`/tracker/${applicationId}`, { preserveScroll: true });
    };

    const filterTabs = [
        { key: 'all', label: 'All active', count: total },
        ...Object.entries(statuses).map(([key, label]) => ({
            key,
            label,
            count: counts[key] ?? 0,
        })),
    ];

    return (
        <AppLayout title="Application Tracker">
            <header className="mb-6">
                <h1 className="text-xl font-semibold text-slate-900">Application tracker</h1>
                <p className="text-sm text-slate-500">Move jobs through your pipeline and keep notes on each one.</p>
            </header>

            <div className="mb-6 flex flex-wrap gap-2">
                {filterTabs.map((tab) => {
                    const active = statusFilter === tab.key;

                    return (
                        <Link
                            key={tab.key}
                            href={`/tracker?status=${tab.key}`}
                            preserveState
                            preserveScroll
                            className={
                                active
                                    ? 'rounded-full bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white'
                                    : 'rounded-full border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50'
                            }
                        >
                            {tab.label} <span className="opacity-75">({tab.count})</span>
                        </Link>
                    );
                })}
            </div>

            {applications.length === 0 && (
                <div className={`${cardClass} p-10 text-center text-sm text-slate-500`}>
                    Nothing here yet. Save or apply to jobs from the Job Feed and they will show up in this tracker.
                </div>
            )}

            <div className="space-y-4">
                {applications.map((application) => {
                    const isEditing = editingId === application.id;

                    return (
                        <article key={application.id} className={`${cardClass} p-4`}>
                            <div className="flex flex-wrap items-start justify-between gap-4">
                                <div className="min-w-0 flex-1">
                                    <a
                                        href={application.job.url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="text-base font-semibold text-slate-900 hover:text-indigo-600"
                                    >
                                        {application.job.title}
                                    </a>
                                    <p className="text-sm text-slate-600">
                                        {application.job.company}
                                        {application.job.location ? ` · ${application.job.location}` : ''}
                                    </p>
                                    <p className="mt-1 text-xs text-slate-500">
                                        Source: {application.job.source}
                                        {application.applied_at && ` · Applied ${formatDateTime(application.applied_at)}`}
                                    </p>
                                </div>

                                <div className="flex items-center gap-2">
                                    <Link href={`/applications/${application.id}/resume`} className={secondaryButtonClass}>
                                        Prepare résumé
                                    </Link>
                                    <select
                                        aria-label="Application status"
                                        className={`${selectClass} w-auto`}
                                        value={application.status}
                                        onChange={(e) => changeStatus(application.id, e.target.value)}
                                    >
                                        {Object.entries(statuses).map(([key, label]) => (
                                            <option key={key} value={key}>
                                                {label}
                                            </option>
                                        ))}
                                    </select>
                                    <button
                                        type="button"
                                        onClick={() => removeApplication(application.id)}
                                        className={dangerButtonClass}
                                    >
                                        Remove
                                    </button>
                                </div>
                            </div>

                            <div className="mt-4 border-t border-slate-100 pt-4">
                                {isEditing ? (
                                    <div className="space-y-2">
                                        <textarea
                                            rows={3}
                                            maxLength={5000}
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                                            placeholder="Recruiter names, next steps, salary notes…"
                                            value={draft}
                                            onChange={(e) => setDraft(e.target.value)}
                                        />
                                        <div className="flex gap-2">
                                            <button
                                                type="button"
                                                onClick={() => saveNotes(application.id)}
                                                className={primaryButtonClass}
                                            >
                                                Save notes
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => setEditingId(null)}
                                                className={secondaryButtonClass}
                                            >
                                                Cancel
                                            </button>
                                        </div>
                                    </div>
                                ) : (
                                    <div className="flex items-start justify-between gap-4">
                                        <p className="whitespace-pre-wrap text-sm text-slate-700">
                                            {application.notes || <span className="text-slate-400">No notes yet.</span>}
                                        </p>
                                        <button
                                            type="button"
                                            onClick={() => startEditing(application)}
                                            className={`${secondaryButtonClass} shrink-0`}
                                        >
                                            {application.notes ? 'Edit notes' : 'Add notes'}
                                        </button>
                                    </div>
                                )}
                            </div>
                        </article>
                    );
                })}
            </div>
        </AppLayout>
    );
}
