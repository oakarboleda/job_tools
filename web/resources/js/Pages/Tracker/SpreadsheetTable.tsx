import { Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type KeyboardEvent } from 'react';
import { formatDateTime } from '../../Components/format';
import { cardClass, dangerButtonClass, primaryButtonClass, secondaryButtonClass, selectClass } from '../../Components/styles';
import type { Application, TrackerColumn } from '../../types';

type Props = {
    applications: Application[];
    columns: TrackerColumn[];
    statuses: Record<string, string>;
    changeStatus: (applicationId: number, status: string) => void;
    removeApplication: (applicationId: number) => void;
};

type DraftCell = {
    key: string;
    value: string;
};

function cellKey(applicationId: number, field: string): string {
    return `${applicationId}:${field}`;
}

export default function SpreadsheetTable({
    applications,
    columns,
    statuses,
    changeStatus,
    removeApplication,
}: Props) {
    const [draft, setDraft] = useState<DraftCell | null>(null);
    const [newColumnName, setNewColumnName] = useState('');
    const [addingColumn, setAddingColumn] = useState(false);
    const [rowDraft, setRowDraft] = useState({
        title: '',
        company: '',
        location: '',
        status: 'saved',
        notes: '',
        url: '',
    });
    const [savingRow, setSavingRow] = useState(false);

    const beginEdit = (key: string, value: string) => {
        setDraft({ key, value });
    };

    const cancelEdit = () => setDraft(null);

    const commitBuiltin = (applicationId: number, field: 'title' | 'company' | 'location' | 'notes', value: string) => {
        if (field === 'notes') {
            router.patch(`/tracker/${applicationId}/notes`, { notes: value }, { preserveScroll: true });
        } else {
            router.patch(`/tracker/${applicationId}/job`, { [field]: value }, { preserveScroll: true });
        }
        setDraft(null);
    };

    const commitCustom = (applicationId: number, columnId: number, value: string) => {
        router.patch(
            `/tracker/${applicationId}/cells/${columnId}`,
            { value },
            { preserveScroll: true },
        );
        setDraft(null);
    };

    const onCellKeyDown = (event: KeyboardEvent<HTMLInputElement | HTMLTextAreaElement>, save: () => void) => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            save();
        }
        if (event.key === 'Escape') {
            event.preventDefault();
            cancelEdit();
        }
    };

    const addColumn = (event: FormEvent) => {
        event.preventDefault();
        const name = newColumnName.trim();
        if (!name) {
            return;
        }

        router.post(
            '/tracker/columns',
            { name },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNewColumnName('');
                    setAddingColumn(false);
                },
            },
        );
    };

    const renameColumn = (column: TrackerColumn) => {
        const name = window.prompt('Rename column', column.name)?.trim();
        if (!name || name === column.name) {
            return;
        }

        router.patch(`/tracker/columns/${column.id}`, { name }, { preserveScroll: true });
    };

    const deleteColumn = (column: TrackerColumn) => {
        if (!window.confirm(`Delete column “${column.name}” and all of its values?`)) {
            return;
        }

        router.delete(`/tracker/columns/${column.id}`, { preserveScroll: true });
    };

    const addRow = (event: FormEvent) => {
        event.preventDefault();
        if (!rowDraft.title.trim() || !rowDraft.company.trim()) {
            return;
        }

        setSavingRow(true);
        router.post(
            '/tracker/rows',
            {
                title: rowDraft.title.trim(),
                company: rowDraft.company.trim(),
                location: rowDraft.location.trim() || null,
                status: rowDraft.status,
                notes: rowDraft.notes.trim() || null,
                url: rowDraft.url.trim() || null,
            },
            {
                preserveScroll: true,
                onFinish: () => setSavingRow(false),
                onSuccess: () =>
                    setRowDraft({
                        title: '',
                        company: '',
                        location: '',
                        status: 'saved',
                        notes: '',
                        url: '',
                    }),
            },
        );
    };

    const renderEditable = (
        key: string,
        display: string,
        onSave: (value: string) => void,
        multiline = false,
    ) => {
        const active = draft?.key === key;

        if (active) {
            const shared = {
                className:
                    'w-full min-w-[8rem] rounded-md border border-indigo-400 bg-white px-2 py-1 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500/20',
                value: draft.value,
                onChange: (event: { target: { value: string } }) =>
                    setDraft({ key, value: event.target.value }),
                onBlur: () => onSave(draft.value),
                onKeyDown: (event: KeyboardEvent<HTMLInputElement | HTMLTextAreaElement>) =>
                    onCellKeyDown(event, () => onSave(draft.value)),
                autoFocus: true,
            };

            if (multiline) {
                return <textarea {...shared} rows={2} />;
            }

            return <input type="text" {...shared} />;
        }

        return (
            <button
                type="button"
                onClick={() => beginEdit(key, display)}
                className="block w-full min-w-[8rem] rounded-md px-1 py-0.5 text-left hover:bg-indigo-50"
            >
                {display ? (
                    <span className={multiline ? 'line-clamp-2 whitespace-pre-wrap' : 'line-clamp-2'}>{display}</span>
                ) : (
                    <span className="text-slate-400">Click to edit</span>
                )}
            </button>
        );
    };

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm text-slate-500">
                    Edit cells inline. Add custom columns for salary, recruiter, follow-up date, and more.
                </p>
                <div className="flex flex-wrap items-center gap-2">
                    {addingColumn ? (
                        <form onSubmit={addColumn} className="flex items-center gap-2">
                            <input
                                type="text"
                                value={newColumnName}
                                onChange={(event) => setNewColumnName(event.target.value)}
                                placeholder="Column name"
                                className="rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                                autoFocus
                            />
                            <button type="submit" className={primaryButtonClass}>
                                Add
                            </button>
                            <button
                                type="button"
                                className={secondaryButtonClass}
                                onClick={() => {
                                    setAddingColumn(false);
                                    setNewColumnName('');
                                }}
                            >
                                Cancel
                            </button>
                        </form>
                    ) : (
                        <button type="button" className={secondaryButtonClass} onClick={() => setAddingColumn(true)}>
                            + Add column
                        </button>
                    )}
                </div>
            </div>

            <div className={`${cardClass} overflow-hidden`}>
                <div className="overflow-x-auto">
                    <table className="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead className="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th className="px-4 py-3">Role</th>
                                <th className="px-4 py-3">Company</th>
                                <th className="px-4 py-3">Location</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3">Applied</th>
                                <th className="px-4 py-3">Notes</th>
                                {columns.map((column) => (
                                    <th key={column.id} className="px-4 py-3">
                                        <div className="flex items-center gap-2 normal-case tracking-normal">
                                            <button
                                                type="button"
                                                onClick={() => renameColumn(column)}
                                                className="font-semibold uppercase tracking-wide text-slate-500 hover:text-indigo-600"
                                                title="Rename column"
                                            >
                                                {column.name}
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => deleteColumn(column)}
                                                className="text-[10px] font-medium text-rose-500 hover:text-rose-700"
                                                title="Delete column"
                                            >
                                                ✕
                                            </button>
                                        </div>
                                    </th>
                                ))}
                                <th className="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 bg-white">
                            {applications.map((application) => (
                                <tr key={application.id} className="align-top hover:bg-slate-50/70">
                                    <td className="px-4 py-3">
                                        {renderEditable(
                                            cellKey(application.id, 'title'),
                                            application.job.title,
                                            (value) => commitBuiltin(application.id, 'title', value),
                                        )}
                                        <a
                                            href={application.job.url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="mt-1 block text-xs text-indigo-600 hover:underline"
                                        >
                                            Open posting
                                        </a>
                                    </td>
                                    <td className="px-4 py-3">
                                        {renderEditable(
                                            cellKey(application.id, 'company'),
                                            application.job.company,
                                            (value) => commitBuiltin(application.id, 'company', value),
                                        )}
                                    </td>
                                    <td className="px-4 py-3">
                                        {renderEditable(
                                            cellKey(application.id, 'location'),
                                            application.job.location ?? '',
                                            (value) => commitBuiltin(application.id, 'location', value),
                                        )}
                                    </td>
                                    <td className="px-4 py-3">
                                        <select
                                            aria-label="Application status"
                                            className={`${selectClass} w-auto`}
                                            value={application.status}
                                            onChange={(event) => changeStatus(application.id, event.target.value)}
                                        >
                                            {Object.entries(statuses).map(([key, label]) => (
                                                <option key={key} value={key}>
                                                    {label}
                                                </option>
                                            ))}
                                        </select>
                                    </td>
                                    <td className="whitespace-nowrap px-4 py-3 text-slate-600">
                                        {application.applied_at ? formatDateTime(application.applied_at) : '—'}
                                    </td>
                                    <td className="min-w-[14rem] px-4 py-3">
                                        {renderEditable(
                                            cellKey(application.id, 'notes'),
                                            application.notes ?? '',
                                            (value) => commitBuiltin(application.id, 'notes', value),
                                            true,
                                        )}
                                    </td>
                                    {columns.map((column) => {
                                        const value = application.cells?.[String(column.id)] ?? '';

                                        return (
                                            <td key={column.id} className="min-w-[10rem] px-4 py-3">
                                                {renderEditable(
                                                    cellKey(application.id, `col:${column.id}`),
                                                    value ?? '',
                                                    (next) => commitCustom(application.id, column.id, next),
                                                )}
                                            </td>
                                        );
                                    })}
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
                            ))}

                            <tr className="bg-slate-50/80">
                                <td className="px-4 py-3" colSpan={6 + columns.length + 1}>
                                    <form onSubmit={addRow} className="flex flex-wrap items-end gap-3">
                                        <label className="text-xs font-medium text-slate-600">
                                            Role
                                            <input
                                                required
                                                value={rowDraft.title}
                                                onChange={(event) =>
                                                    setRowDraft((current) => ({ ...current, title: event.target.value }))
                                                }
                                                className="mt-1 block w-44 rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
                                                placeholder="New role"
                                            />
                                        </label>
                                        <label className="text-xs font-medium text-slate-600">
                                            Company
                                            <input
                                                required
                                                value={rowDraft.company}
                                                onChange={(event) =>
                                                    setRowDraft((current) => ({
                                                        ...current,
                                                        company: event.target.value,
                                                    }))
                                                }
                                                className="mt-1 block w-40 rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
                                                placeholder="Company"
                                            />
                                        </label>
                                        <label className="text-xs font-medium text-slate-600">
                                            Location
                                            <input
                                                value={rowDraft.location}
                                                onChange={(event) =>
                                                    setRowDraft((current) => ({
                                                        ...current,
                                                        location: event.target.value,
                                                    }))
                                                }
                                                className="mt-1 block w-36 rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
                                                placeholder="Optional"
                                            />
                                        </label>
                                        <label className="text-xs font-medium text-slate-600">
                                            Status
                                            <select
                                                value={rowDraft.status}
                                                onChange={(event) =>
                                                    setRowDraft((current) => ({
                                                        ...current,
                                                        status: event.target.value,
                                                    }))
                                                }
                                                className="mt-1 block rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
                                            >
                                                {Object.entries(statuses).map(([key, label]) => (
                                                    <option key={key} value={key}>
                                                        {label}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                        <label className="text-xs font-medium text-slate-600">
                                            URL
                                            <input
                                                type="url"
                                                value={rowDraft.url}
                                                onChange={(event) =>
                                                    setRowDraft((current) => ({ ...current, url: event.target.value }))
                                                }
                                                className="mt-1 block w-56 rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
                                                placeholder="Optional posting URL"
                                            />
                                        </label>
                                        <button type="submit" className={primaryButtonClass} disabled={savingRow}>
                                            {savingRow ? 'Adding…' : '+ Add row'}
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}
