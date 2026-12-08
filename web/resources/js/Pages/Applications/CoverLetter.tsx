import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { cardClass, inputClass, primaryButtonClass } from '../../Components/styles';
import AppLayout from '../../Layouts/AppLayout';

type Props = {
    application: {
        id: number;
        cover_letter_url: string | null;
        job: { title: string; company: string };
    };
    defaultFolderId: string | null;
    defaultText: string;
    googleConnected: boolean;
};

export default function CoverLetter({ application, defaultFolderId, defaultText, googleConnected }: Props) {
    const form = useForm({
        folder_id: defaultFolderId ?? '',
        text: defaultText,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`/applications/${application.id}/cover-letter`, { preserveScroll: true });
    };

    return (
        <AppLayout title="Cover letter">
            <header className="mb-6">
                <h1 className="text-xl font-semibold text-slate-900">Save cover letter</h1>
                <p className="text-sm text-slate-500">
                    {application.job.company} — {application.job.title}
                </p>
            </header>

            {!googleConnected && (
                <p className="mb-4 text-sm text-amber-700">Connect Google Drive in résumé settings first.</p>
            )}

            <form onSubmit={submit} className={`${cardClass} max-w-3xl space-y-4 p-5`}>
                <label className="block text-sm">
                    <span className="mb-1 block font-medium text-slate-700">Destination folder ID</span>
                    <input
                        className={inputClass}
                        value={form.data.folder_id}
                        onChange={(event) => form.setData('folder_id', event.target.value)}
                        required
                    />
                </label>
                <label className="block text-sm">
                    <span className="mb-1 block font-medium text-slate-700">Letter</span>
                    <textarea
                        className={inputClass}
                        rows={14}
                        value={form.data.text}
                        onChange={(event) => form.setData('text', event.target.value)}
                        required
                    />
                </label>
                <button type="submit" className={primaryButtonClass} disabled={form.processing || !googleConnected}>
                    Save cover letter to Google Drive
                </button>
                {application.cover_letter_url && (
                    <p className="text-sm">
                        <a href={application.cover_letter_url} className="text-indigo-700 underline" target="_blank" rel="noreferrer">
                            Open saved cover letter
                        </a>
                    </p>
                )}
            </form>
        </AppLayout>
    );
}
