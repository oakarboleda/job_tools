import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import BulletScore from './BulletScore';
import { cardClass } from './styles';

export type SavedResume = {
    id: number;
    positionId: number;
    prepareUrl: string;
    version: string | null;
    company: string;
    title: string;
    headline?: string | null;
    createdAt: string;
    url: string | null;
    downloadUrl?: string | null;
    bullets: { id: string; text: string; score: number }[];
};

export default function ResumeHistory({ documents }: { documents: SavedResume[] }) {
    const [deletingId, setDeletingId] = useState<number | null>(null);
    const byPosition = new Map<number, SavedResume[]>();
    for (const resume of documents) {
        const versions = byPosition.get(resume.positionId) ?? [];
        versions.push(resume);
        byPosition.set(resume.positionId, versions);
    }

    const remove = (resume: SavedResume) => {
        if (deletingId !== null) {
            return;
        }

        const label = [resume.version, resume.headline || resume.title].filter(Boolean).join(' · ');
        if (!window.confirm(`Delete generated résumé${label ? ` “${label}”` : ''}?`)) {
            return;
        }

        setDeletingId(resume.id);
        router.delete(`/profile/documents/${resume.id}`, {
            preserveScroll: true,
            onFinish: () => setDeletingId(null),
        });
    };

    return (
        <section className={`${cardClass} p-5`} aria-labelledby="resume-history-heading">
            <h2 id="resume-history-heading" className="mb-3 font-semibold text-slate-900">Generated résumés</h2>
            {documents.length === 0 ? (
                <p className="text-sm text-slate-600">No résumés generated yet.</p>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-slate-200 text-slate-600">
                            <tr>
                                <th scope="col" className="p-2">Target role</th>
                                <th scope="col" className="p-2">Version</th>
                                <th scope="col" className="p-2">Generated</th>
                                <th scope="col" className="p-2">Selected bullets</th>
                                <th scope="col" className="p-2">Average bullet score</th>
                                <th scope="col" className="p-2">Document</th>
                            </tr>
                        </thead>
                        {[...byPosition.entries()].map(([positionId, versions]) => (
                            <tbody key={positionId} className="divide-y divide-slate-100 border-b border-slate-200">
                                {versions.map((resume, index) => {
                                    const highestScore = resume.bullets.reduce((highest, bullet) => Math.max(highest, bullet.score), 0);
                                    const average = resume.bullets.length
                                        ? resume.bullets.reduce((total, bullet) => total + bullet.score, 0) / resume.bullets.length
                                        : null;
                                    return (
                                        <tr key={resume.id} className="align-top">
                                            {index === 0 && (
                                                <th scope="rowgroup" rowSpan={versions.length} className="min-w-40 p-2 font-normal">
                                                    <Link href={resume.prepareUrl} className="font-semibold text-indigo-700 underline">{resume.title}</Link>
                                                    <span className="block">{resume.company}</span>
                                                    {resume.headline && (
                                                        <span className="mt-1 block text-xs text-slate-500">Headline: {resume.headline}</span>
                                                    )}
                                                </th>
                                            )}
                                            <td className="p-2">{resume.version ?? '—'}</td>
                                            <td className="p-2 whitespace-nowrap">
                                                <time dateTime={resume.createdAt}>{new Date(resume.createdAt).toLocaleDateString()}</time>
                                            </td>
                                            <td className="min-w-32 p-2">
                                                {resume.bullets.length ? (
                                                    <details>
                                                        <summary className="cursor-pointer">{resume.bullets.length} selected</summary>
                                                        <ul className="mt-2 max-w-md list-disc space-y-1 pl-4">
                                                            {resume.bullets.map((bullet) => (
                                                                <li key={bullet.id}>
                                                                    <div className="flex items-start justify-between gap-3">
                                                                        <span>{bullet.text}</span>
                                                                        <BulletScore score={bullet.score} max={highestScore} />
                                                                    </div>
                                                                </li>
                                                            ))}
                                                    </ul>
                                                </details>
                                            ) : '—'}
                                        </td>
                                        <td className="p-2">{average === null ? '—' : average.toFixed(2)}</td>
                                        <td className="space-x-2 p-2 whitespace-nowrap">
                                            {resume.url && (resume.url.startsWith('/') ? (
                                                <Link href={resume.url} className="text-indigo-700 underline">Preview</Link>
                                            ) : (
                                                <a href={resume.url} target="_blank" rel="noreferrer" className="text-indigo-700 underline">Open</a>
                                            ))}
                                            {resume.downloadUrl && (
                                                <a href={resume.downloadUrl} className="text-indigo-700 underline">DOCX</a>
                                            )}
                                            <button
                                                type="button"
                                                className="cursor-pointer text-red-600 underline disabled:cursor-not-allowed disabled:opacity-50"
                                                disabled={deletingId === resume.id}
                                                onClick={() => remove(resume)}
                                            >
                                                {deletingId === resume.id ? 'Deleting…' : 'Delete'}
                                            </button>
                                        </td>
                                    </tr>
                                );
                            })}
                            </tbody>
                        ))}
                    </table>
                </div>
            )}
        </section>
    );
}
