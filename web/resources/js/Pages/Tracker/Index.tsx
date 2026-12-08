import { Link, router } from '@inertiajs/react';
import { useEffect, useMemo, useState, type DragEvent, type FormEvent } from 'react';
import { formatDateTime } from '../../Components/format';
import {
    cardClass,
    dangerButtonClass,
    primaryButtonClass,
    secondaryButtonClass,
    selectClass,
} from '../../Components/styles';
import AppLayout from '../../Layouts/AppLayout';
import type { Application } from '../../types';

type ViewMode = 'list' | 'table' | 'kanban';

type Props = {
    statusFilter: string;
    counts: Record<string, number>;
    statuses: Record<string, string>;
    applications: Application[];
};

const VIEW_STORAGE_KEY = 'careersift.tracker.view';
const VIEW_MODES: { key: ViewMode; label: string }[] = [
    { key: 'list', label: 'List' },
    { key: 'table', label: 'Table' },
    { key: 'kanban', label: 'Kanban' },
];

const STATUS_BADGE: Record<string, string> = {
    saved: 'bg-slate-100 text-slate-700',
    applied: 'bg-sky-100 text-sky-800',
    interviewing: 'bg-amber-100 text-amber-900',
    offer: 'bg-emerald-100 text-emerald-800',
    rejected: 'bg-rose-100 text-rose-800',
    dismissed: 'bg-slate-100 text-slate-500',
};

function isViewMode(value: string | null): value is ViewMode {
    return value === 'list' || value === 'table' || value === 'kanban';
}

function statusBadgeClass(status: string): string {
    return STATUS_BADGE[status] ?? 'bg-slate-100 text-slate-700';
}

export default function Index({ statusFilter, counts, statuses, applications }: Props) {
    const [view, setView] = useState<ViewMode>('list');
    const [editingId, setEditingId] = useState<number | null>(null);
    const [draft, setDraft] = useState('');
    const [draggingId, setDraggingId] = useState<number | null>(null);
    const [dropTarget, setDropTarget] = useState<string | null>(null);

    useEffect(() => {
        const stored = window.localStorage.getItem(VIEW_STORAGE_KEY);
        if (isViewMode(stored)) {
            setView(stored);
        }
    }, []);

    const setViewMode = (next: ViewMode) => {
        setView(next);
        window.localStorage.setItem(VIEW_STORAGE_KEY, next);
    };

    const total = Object.entries(counts)
        .filter(([status]) => status !== 'dismissed')
        .reduce((sum, [, count]) => sum + count, 0);

    const kanbanColumns = useMemo(() => {
        const entries = Object.entries(statuses);
        if (statusFilter === 'all') {
            return entries.filter(([key]) => key !== 'dismissed');
        }

        return entries.filter(([key]) => key === statusFilter);
    }, [statusFilter, statuses]);

    const applicationsByStatus = useMemo(() => {
        const grouped: Record<string, Application[]> = {};
        for (const key of Object.keys(statuses)) {
            grouped[key] = [];
        }
        for (const application of applications) {
            (grouped[application.status] ??= []).push(application);
        }
        return grouped;
    }, [applications, statuses]);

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

    const onDragStart = (event: DragEvent<HTMLElement>, applicationId: number) => {
        event.dataTransfer.setData('text/plain', String(applicationId));
        event.dataTransfer.effectAllowed = 'move';
        setDraggingId(applicationId);
    };

    const onDragEnd = () => {
        setDraggingId(null);
        setDropTarget(null);
    };

    const onColumnDragOver = (event: DragEvent<HTMLElement>, status: string) => {
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        setDropTarget(status);
    };

    const onColumnDrop = (event: DragEvent<HTMLElement>, status: string) => {
        event.preventDefault();
        const rawId = event.dataTransfer.getData('text/plain');
        const applicationId = Number(rawId);
        setDraggingId(null);
        setDropTarget(null);

        if (!Number.isFinite(applicationId) || applicationId <= 0) {
            return;
        }

        const application = applications.find((item) => item.id === applicationId);
        if (!application || application.status === status) {
            return;
        }

        changeStatus(applicationId, status);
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
            <header className="mb-6 flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 className="text-xl font-semibold text-slate-900">Application tracker</h1>
                    <p className="text-sm text-slate-500">
                        Move jobs through your pipeline and keep notes on each one.
                    </p>
                </div>

                <div
                    className="inline-flex rounded-lg border border-slate-300 bg-white p-1"
                    role="group"
                    aria-label="Tracker layout"
                >
                    {VIEW_MODES.map((mode) => {
                        const active = view === mode.key;

                        return (
                            <button
                                key={mode.key}
                                type="button"
                                onClick={() => setViewMode(mode.key)}
                                className={
                                    active
                                        ? 'rounded-md bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white'
                                        : 'rounded-md px-3 py-1.5 text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900'
                                }
                                aria-pressed={active}
                            >
                                {mode.label}
                            </button>
                        );
                    })}
                </div>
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

            {applications.length > 0 && view === 'list' && (
                <ListView
                    applications={applications}
                    statuses={statuses}
                    editingId={editingId}
                    draft={draft}
                    setDraft={setDraft}
                    startEditing={startEditing}
                    saveNotes={saveNotes}
                    changeStatus={changeStatus}
                    removeApplication={removeApplication}
                    cancelEditing={() => setEditingId(null)}
                />
            )}

            {applications.length > 0 && view === 'table' && (
                <TableView
                    applications={applications}
                    statuses={statuses}
                    editingId={editingId}
                    draft={draft}
                    setDraft={setDraft}
                    startEditing={startEditing}
                    saveNotes={saveNotes}
                    changeStatus={changeStatus}
                    removeApplication={removeApplication}
                    cancelEditing={() => setEditingId(null)}
                />
            )}

            {applications.length > 0 && view === 'kanban' && (
                <KanbanView
                    columns={kanbanColumns}
                    applicationsByStatus={applicationsByStatus}
                    statuses={statuses}
                    draggingId={draggingId}
                    dropTarget={dropTarget}
                    editingId={editingId}
                    draft={draft}
                    setDraft={setDraft}
                    startEditing={startEditing}
                    saveNotes={saveNotes}
                    removeApplication={removeApplication}
                    cancelEditing={() => setEditingId(null)}
                    onDragStart={onDragStart}
                    onDragEnd={onDragEnd}
                    onColumnDragOver={onColumnDragOver}
                    onColumnDrop={onColumnDrop}
                />
            )}
        </AppLayout>
    );
}

type SharedActions = {
    applications: Application[];
    statuses: Record<string, string>;
    editingId: number | null;
    draft: string;
    setDraft: (value: string) => void;
    startEditing: (application: Application) => void;
    saveNotes: (applicationId: number) => void;
    changeStatus: (applicationId: number, status: string) => void;
    removeApplication: (applicationId: number) => void;
    cancelEditing: () => void;
};

function NotesEditor({
    application,
    editingId,
    draft,
    setDraft,
    startEditing,
    saveNotes,
    cancelEditing,
    compact = false,
}: {
    application: Application;
    editingId: number | null;
    draft: string;
    setDraft: (value: string) => void;
    startEditing: (application: Application) => void;
    saveNotes: (applicationId: number) => void;
    cancelEditing: () => void;
    compact?: boolean;
}) {
    const isEditing = editingId === application.id;

    if (isEditing) {
        const onSubmit = (event: FormEvent) => {
            event.preventDefault();
            saveNotes(application.id);
        };

        return (
            <form onSubmit={onSubmit} className="space-y-2">
                <textarea
                    rows={compact ? 2 : 3}
                    maxLength={5000}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                    placeholder="Recruiter names, next steps, salary notes…"
                    value={draft}
                    onChange={(e) => setDraft(e.target.value)}
                    autoFocus
                />
                <div className="flex gap-2">
                    <button type="submit" className={primaryButtonClass}>
                        Save notes
                    </button>
                    <button type="button" onClick={cancelEditing} className={secondaryButtonClass}>
                        Cancel
                    </button>
                </div>
            </form>
        );
    }

    return (
        <div className="flex items-start justify-between gap-3">
            <p className={`whitespace-pre-wrap text-sm text-slate-700 ${compact ? 'line-clamp-3' : ''}`}>
                {application.notes || <span className="text-slate-400">No notes yet.</span>}
            </p>
            <button
                type="button"
                onClick={() => startEditing(application)}
                className={`${secondaryButtonClass} shrink-0`}
            >
                {application.notes ? 'Edit' : 'Add notes'}
            </button>
        </div>
    );
}

function StatusSelect({
    application,
    statuses,
    changeStatus,
}: {
    application: Application;
    statuses: Record<string, string>;
    changeStatus: (applicationId: number, status: string) => void;
}) {
    return (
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
    );
}

function JobMeta({ application }: { application: Application }) {
    return (
        <>
            <p className="text-sm text-slate-600">
                {application.job.company}
                {application.job.location ? ` · ${application.job.location}` : ''}
            </p>
            <p className="mt-1 text-xs text-slate-500">
                Source: {application.job.source}
                {application.applied_at && ` · Applied ${formatDateTime(application.applied_at)}`}
            </p>
        </>
    );
}

function ListView({
    applications,
    statuses,
    editingId,
    draft,
    setDraft,
    startEditing,
    saveNotes,
    changeStatus,
    removeApplication,
    cancelEditing,
}: SharedActions) {
    return (
        <div className="space-y-4">
            {applications.map((application) => (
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
                            <JobMeta application={application} />
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <Link href={`/applications/${application.id}/resume`} className={secondaryButtonClass}>
                                Prepare résumé
                            </Link>
                            <StatusSelect
                                application={application}
                                statuses={statuses}
                                changeStatus={changeStatus}
                            />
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
                        <NotesEditor
                            application={application}
                            editingId={editingId}
                            draft={draft}
                            setDraft={setDraft}
                            startEditing={startEditing}
                            saveNotes={saveNotes}
                            cancelEditing={cancelEditing}
                        />
                    </div>
                </article>
            ))}
        </div>
    );
}

function TableView({
    applications,
    statuses,
    editingId,
    draft,
    setDraft,
    startEditing,
    saveNotes,
    changeStatus,
    removeApplication,
    cancelEditing,
}: SharedActions) {
    return (
        <div className={`${cardClass} overflow-hidden`}>
            <div className="overflow-x-auto">
                <table className="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead className="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th className="px-4 py-3">Role</th>
                            <th className="px-4 py-3">Company</th>
                            <th className="px-4 py-3">Status</th>
                            <th className="px-4 py-3">Applied</th>
                            <th className="px-4 py-3">Notes</th>
                            <th className="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100 bg-white">
                        {applications.map((application) => {
                            const isEditing = editingId === application.id;

                            return (
                                <tr key={application.id} className="align-top hover:bg-slate-50/70">
                                    <td className="px-4 py-3">
                                        <a
                                            href={application.job.url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="font-medium text-slate-900 hover:text-indigo-600"
                                        >
                                            {application.job.title}
                                        </a>
                                        <p className="mt-0.5 text-xs text-slate-500">
                                            {application.job.location || 'Location n/a'} · {application.job.source}
                                        </p>
                                    </td>
                                    <td className="px-4 py-3 text-slate-700">{application.job.company}</td>
                                    <td className="px-4 py-3">
                                        <StatusSelect
                                            application={application}
                                            statuses={statuses}
                                            changeStatus={changeStatus}
                                        />
                                    </td>
                                    <td className="whitespace-nowrap px-4 py-3 text-slate-600">
                                        {application.applied_at ? formatDateTime(application.applied_at) : '—'}
                                    </td>
                                    <td className="min-w-[16rem] px-4 py-3">
                                        {isEditing ? (
                                            <NotesEditor
                                                application={application}
                                                editingId={editingId}
                                                draft={draft}
                                                setDraft={setDraft}
                                                startEditing={startEditing}
                                                saveNotes={saveNotes}
                                                cancelEditing={cancelEditing}
                                                compact
                                            />
                                        ) : (
                                            <button
                                                type="button"
                                                onClick={() => startEditing(application)}
                                                className="max-w-xs text-left text-slate-700 hover:text-indigo-600"
                                            >
                                                <span className="line-clamp-2">
                                                    {application.notes || (
                                                        <span className="text-slate-400">Add notes…</span>
                                                    )}
                                                </span>
                                            </button>
                                        )}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex flex-wrap justify-end gap-2">
                                            <Link
                                                href={`/applications/${application.id}/resume`}
                                                className={secondaryButtonClass}
                                            >
                                                Résumé
                                            </Link>
                                            <button
                                                type="button"
                                                onClick={() => removeApplication(application.id)}
                                                className={dangerButtonClass}
                                            >
                                                Remove
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

function KanbanView({
    columns,
    applicationsByStatus,
    statuses,
    draggingId,
    dropTarget,
    editingId,
    draft,
    setDraft,
    startEditing,
    saveNotes,
    removeApplication,
    cancelEditing,
    onDragStart,
    onDragEnd,
    onColumnDragOver,
    onColumnDrop,
}: {
    columns: [string, string][];
    applicationsByStatus: Record<string, Application[]>;
    statuses: Record<string, string>;
    draggingId: number | null;
    dropTarget: string | null;
    editingId: number | null;
    draft: string;
    setDraft: (value: string) => void;
    startEditing: (application: Application) => void;
    saveNotes: (applicationId: number) => void;
    removeApplication: (applicationId: number) => void;
    cancelEditing: () => void;
    onDragStart: (event: DragEvent<HTMLElement>, applicationId: number) => void;
    onDragEnd: () => void;
    onColumnDragOver: (event: DragEvent<HTMLElement>, status: string) => void;
    onColumnDrop: (event: DragEvent<HTMLElement>, status: string) => void;
}) {
    return (
        <div className="-mx-4 overflow-x-auto px-4 pb-2">
            <div className="flex min-w-max gap-4">
                {columns.map(([status, label]) => {
                    const cards = applicationsByStatus[status] ?? [];
                    const isDropTarget = dropTarget === status;

                    return (
                        <section
                            key={status}
                            className={`flex w-72 shrink-0 flex-col rounded-xl border bg-slate-50/80 ${
                                isDropTarget ? 'border-indigo-400 ring-2 ring-indigo-200' : 'border-slate-200'
                            }`}
                            onDragOver={(event) => onColumnDragOver(event, status)}
                            onDrop={(event) => onColumnDrop(event, status)}
                            aria-label={`${label} column`}
                        >
                            <header className="flex items-center justify-between gap-2 border-b border-slate-200 px-3 py-2.5">
                                <div className="flex items-center gap-2">
                                    <span
                                        className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ${statusBadgeClass(status)}`}
                                    >
                                        {label}
                                    </span>
                                </div>
                                <span className="text-xs font-medium text-slate-500">{cards.length}</span>
                            </header>

                            <div className="flex flex-1 flex-col gap-3 p-3">
                                {cards.length === 0 && (
                                    <p className="rounded-lg border border-dashed border-slate-200 px-3 py-6 text-center text-xs text-slate-400">
                                        Drop jobs here
                                    </p>
                                )}

                                {cards.map((application) => (
                                    <KanbanCard
                                        key={application.id}
                                        application={application}
                                        statuses={statuses}
                                        dragging={draggingId === application.id}
                                        editingId={editingId}
                                        draft={draft}
                                        setDraft={setDraft}
                                        startEditing={startEditing}
                                        saveNotes={saveNotes}
                                        removeApplication={removeApplication}
                                        cancelEditing={cancelEditing}
                                        onDragStart={onDragStart}
                                        onDragEnd={onDragEnd}
                                    />
                                ))}
                            </div>
                        </section>
                    );
                })}
            </div>
            <p className="mt-3 text-xs text-slate-500">Drag a card onto another column to update its status.</p>
        </div>
    );
}

function KanbanCard({
    application,
    statuses,
    dragging,
    editingId,
    draft,
    setDraft,
    startEditing,
    saveNotes,
    removeApplication,
    cancelEditing,
    onDragStart,
    onDragEnd,
}: {
    application: Application;
    statuses: Record<string, string>;
    dragging: boolean;
    editingId: number | null;
    draft: string;
    setDraft: (value: string) => void;
    startEditing: (application: Application) => void;
    saveNotes: (applicationId: number) => void;
    removeApplication: (applicationId: number) => void;
    cancelEditing: () => void;
    onDragStart: (event: DragEvent<HTMLElement>, applicationId: number) => void;
    onDragEnd: () => void;
}) {
    return (
        <article
            draggable={editingId !== application.id}
            onDragStart={(event) => onDragStart(event, application.id)}
            onDragEnd={onDragEnd}
            className={`${cardClass} cursor-grab p-3 active:cursor-grabbing ${
                dragging ? 'opacity-60 ring-2 ring-indigo-300' : ''
            }`}
        >
            <a
                href={application.job.url}
                target="_blank"
                rel="noreferrer"
                className="text-sm font-semibold text-slate-900 hover:text-indigo-600"
                onClick={(event) => event.stopPropagation()}
            >
                {application.job.title}
            </a>
            <p className="mt-1 text-xs text-slate-600">{application.job.company}</p>
            {application.job.location && (
                <p className="mt-0.5 text-xs text-slate-500">{application.job.location}</p>
            )}

            <div className="mt-3 space-y-2 border-t border-slate-100 pt-3">
                <NotesEditor
                    application={application}
                    editingId={editingId}
                    draft={draft}
                    setDraft={setDraft}
                    startEditing={startEditing}
                    saveNotes={saveNotes}
                    cancelEditing={cancelEditing}
                    compact
                />

                <div className="flex flex-wrap gap-2">
                    <Link href={`/applications/${application.id}/resume`} className={secondaryButtonClass}>
                        Résumé
                    </Link>
                    <button
                        type="button"
                        onClick={() => removeApplication(application.id)}
                        className={dangerButtonClass}
                    >
                        Remove
                    </button>
                </div>
            </div>

            <span className="sr-only">Status: {statuses[application.status] ?? application.status}</span>
        </article>
    );
}
