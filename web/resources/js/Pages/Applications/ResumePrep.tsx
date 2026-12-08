import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { cardClass, primaryButtonClass, secondaryButtonClass } from '../../Components/styles';
import AppLayout from '../../Layouts/AppLayout';
import { createGenerationId, formatVersionLabel, chicagoDateParts, buildResumeDocumentName } from '../../resume/versioning';

type Props = {
    application: {
        id: number;
        status: string;
        required_qualifications: string | null;
        preferred_qualifications: string | null;
        job_description_snapshot: string | null;
        resume_version: string | null;
        resume_url: string | null;
        job: {
            id: number;
            title: string;
            company: string;
            url: string;
            description: string | null;
        };
    };
    settingsComplete: boolean;
    googleConnected: boolean;
    defaultFolderId: string | null;
    defaultFolderName: string | null;
    latestDocument: {
        generation_id: string;
        version_label: string | null;
        document_url: string | null;
        status: string;
        history_logged: boolean;
    } | null;
};

export default function ResumePrep({
    application,
    settingsComplete,
    googleConnected,
    defaultFolderId,
    defaultFolderName,
    latestDocument,
}: Props) {
    const [status, setStatus] = useState('Review the posting, then load the library and save explicitly.');
    const [folderId, setFolderId] = useState(defaultFolderId ?? '');
    const [generationId] = useState(() => latestDocument?.generation_id ?? createGenerationId());
    const [busy, setBusy] = useState(false);
    const [documentUrl, setDocumentUrl] = useState(latestDocument?.document_url ?? application.resume_url);

    const csrf = () =>
        (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';

    const loadLibrary = async () => {
        setBusy(true);
        setStatus('Loading content library from Google Sheets…');
        try {
            const response = await fetch(`/applications/${application.id}/resume/library`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
                credentials: 'same-origin',
            });
            const payload = await response.json();
            if (!response.ok) {
                throw new Error(payload.message ?? 'Could not load library.');
            }
            const sheetNames = Object.keys(payload.sheets ?? {});
            setStatus(`Loaded library tabs: ${sheetNames.join(', ') || '(none)'}. Review selections in CareerSift, then confirm save.`);
        } catch (error) {
            setStatus(error instanceof Error ? error.message : 'Could not load library.');
        } finally {
            setBusy(false);
        }
    };

    const saveResume = async () => {
        if (!folderId) {
            setStatus('Choose a destination folder ID first.');
            return;
        }
        if (!window.confirm('Save résumé to Google Drive? This will not mark the application as Applied.')) {
            return;
        }

        setBusy(true);
        const ymd = chicagoDateParts().ymd;
        const versionLabel = formatVersionLabel(ymd, 1);
        const documentName = buildResumeDocumentName(application.job.company, application.job.title, versionLabel);
        const selection = {
            generationId,
            company: application.job.company,
            title: application.job.title,
            jobUrl: application.job.url,
        };
        const replacements = {
            '{{JOB_TITLE}}': application.job.title,
            '{{PROFESSIONAL_SUMMARY}}': application.job_description_snapshot?.slice(0, 400) ?? '',
        };
        const history = {
            resumeId: generationId,
            company: application.job.company,
            targetTitle: application.job.title,
            date: ymd,
            document: '',
            selectedSkillIds: '',
            selectedBulletIds: '',
            summaryId: '',
            jobPostingUrl: application.job.url,
            status: 'Generated',
            notes: `version=${versionLabel}; folder=${folderId}`,
        };

        try {
            const response = await fetch(`/applications/${application.id}/resume/save`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    generation_id: generationId,
                    version_label: versionLabel,
                    folder_id: folderId,
                    document_name: documentName,
                    replacements,
                    selection,
                    history,
                    confirm: true,
                }),
            });
            const payload = await response.json();
            if (!response.ok) {
                throw new Error(payload.message ?? 'Save failed.');
            }
            setDocumentUrl(payload.document?.document_url ?? null);
            setStatus(
                payload.duplicate
                    ? 'Existing generation reused; no duplicate Doc created.'
                    : `Saved ${payload.document?.version_label}. Application status remains ${payload.application_status}.`,
            );
        } catch (error) {
            setStatus(error instanceof Error ? error.message : 'Save failed.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <AppLayout title="Prepare résumé">
            <header className="mb-6">
                <h1 className="text-xl font-semibold text-slate-900">Prepare résumé</h1>
                <p className="text-sm text-slate-500">
                    {application.job.company} — {application.job.title}
                </p>
            </header>

            {(!settingsComplete || !googleConnected) && (
                <div className={`${cardClass} mb-4 border-amber-200 bg-amber-50 p-4 text-sm text-amber-900`}>
                    Connect Google and complete{' '}
                    <Link href="/resume-settings" className="underline">
                        résumé settings
                    </Link>{' '}
                    before generating.
                </div>
            )}

            <section className={`${cardClass} mb-4 space-y-3 p-5`}>
                <p className="text-sm text-slate-600">
                    Required qualifications: {application.required_qualifications || '—'}
                </p>
                <p className="text-sm text-slate-600">
                    Preferred qualifications: {application.preferred_qualifications || '—'}
                </p>
                <label className="block text-sm">
                    <span className="mb-1 block font-medium text-slate-700">
                        Destination folder ID {defaultFolderName ? `(default: ${defaultFolderName})` : ''}
                    </span>
                    <input
                        className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        value={folderId}
                        onChange={(event) => setFolderId(event.target.value)}
                    />
                </label>
                <div className="flex flex-wrap gap-2">
                    <button type="button" className={secondaryButtonClass} disabled={busy} onClick={loadLibrary}>
                        Load library and match
                    </button>
                    <button type="button" className={primaryButtonClass} disabled={busy} onClick={saveResume}>
                        Confirm save résumé to Google Drive
                    </button>
                    <Link href={`/applications/${application.id}/cover-letter`} className={secondaryButtonClass}>
                        Cover letter
                    </Link>
                </div>
                <p className="text-sm text-slate-600" role="status">
                    {status}
                </p>
                {documentUrl && (
                    <p className="text-sm">
                        <a href={documentUrl} className="text-indigo-700 underline" target="_blank" rel="noreferrer">
                            Open generated Doc
                        </a>
                    </p>
                )}
                <p className="text-xs text-slate-400">generation_id: {generationId}</p>
            </section>
        </AppLayout>
    );
}
