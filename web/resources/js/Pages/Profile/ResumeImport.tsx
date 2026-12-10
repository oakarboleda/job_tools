import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { cardClass, secondaryButtonClass } from '../../Components/styles';

export type ImportRecord = {
    id: string;
    original_filename: string;
    status: 'processing' | 'completed' | 'failed';
    error: string | null;
};

type UploadError = { id: number; message: string };

let nextErrorId = 0;

export default function ResumeImport({
    imports, disabled, busy, onBusy, onImported,
}: {
    imports: ImportRecord[];
    disabled: boolean;
    busy: boolean;
    onBusy: (busy: boolean) => void;
    onImported: (profile: unknown) => void;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [active, setActive] = useState('');
    const [progress, setProgress] = useState(0);
    const [errors, setErrors] = useState<UploadError[]>([]);
    const [dismissing, setDismissing] = useState<string | null>(null);

    async function upload(files: File[]) {
        if (disabled || busy || files.length === 0) return;

        onBusy(true);
        setErrors([]);
        try {
            for (const [index, file] of files.entries()) {
                if (file.size > 5 * 1024 * 1024 || !/\.(pdf|docx|txt)$/i.test(file.name)) {
                    setErrors((previous) => [...previous, {
                        id: ++nextErrorId,
                        message: `${file.name} — choose a PDF, DOCX, or TXT file up to 5 MB.`,
                    }]);
                    continue;
                }

                setActive(`${file.name} (${index + 1} of ${files.length})`);
                setProgress(0);
                await new Promise<void>((resolve) => {
                    function fail(message: string) {
                        setErrors((previous) => [...previous, { id: ++nextErrorId, message: `${file.name} — ${message}` }]);
                    }

                    router.post('/profile/resumes', { resume: file }, {
                        forceFormData: true,
                        preserveScroll: true,
                        errorBag: 'resumeImport',
                        onProgress: (event) => setProgress(event?.percentage ?? 0),
                        onSuccess: (page) => onImported(page.props.profile),
                        onError: (payload) => fail(String(payload.resume ?? 'Import failed.')),
                        onNetworkError: () => { fail('The connection was interrupted.'); return false; },
                        onHttpException: () => { fail('The server could not complete the import.'); return false; },
                        onFinish: () => resolve(),
                    });
                });
            }
        } finally {
            setActive('');
            onBusy(false);
        }
    }

    function dismissImport(id: string) {
        if (dismissing) return;
        setDismissing(id);
        router.delete(`/profile/resumes/${id}`, {
            preserveScroll: true,
            onFinish: () => setDismissing(null),
        });
    }

    return (
        <section className={`${cardClass} space-y-4 p-5`} aria-labelledby="resume-import-title">
            <h2 id="resume-import-title" className="text-base font-semibold text-slate-900">Import resume</h2>
            <div className="space-y-2 rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-5 text-center"
                onDragOver={(event) => { event.preventDefault(); event.dataTransfer.dropEffect = disabled || busy ? 'none' : 'copy'; }}
                onDrop={(event) => { event.preventDefault(); void upload(Array.from(event.dataTransfer.files)); }}>
                <input ref={input} type="file" className="hidden" multiple accept=".pdf,.docx,.txt" disabled={disabled || busy}
                    onChange={(event) => {
                        void upload(Array.from(event.currentTarget.files ?? []));
                        event.currentTarget.value = '';
                    }} />
                <button type="button" className={secondaryButtonClass} disabled={disabled || busy} onClick={() => input.current?.click()}>
                    Choose files
                </button>
                <p className="text-sm text-slate-600">Drop PDF, DOCX, or TXT files here. Up to 5 MB each.</p>
                <p className="text-xs text-slate-500">Resume text is sent to the configured AI provider to fill your profile.</p>
                {disabled && !busy && <p className="text-xs text-slate-600">Save your changes before importing.</p>}
            </div>
            {active && (
                <div className="space-y-1 text-sm text-slate-700" role="status">
                    <p>{progress >= 100 ? 'Reading' : 'Uploading'} {active}</p>
                    {progress < 100 && <progress aria-label="Upload progress" className="w-full" max={100} value={progress} />}
                </div>
            )}
            {errors.length > 0 && (
                <ul role="alert" className="space-y-2">
                    {errors.map((error) => (
                        <li key={error.id} className="flex items-start justify-between gap-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
                            <span className="min-w-0">{error.message}</span>
                            <button type="button" className={secondaryButtonClass} aria-label="Dismiss error"
                                onClick={() => setErrors((previous) => previous.filter((row) => row.id !== error.id))}>
                                Close
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {imports.length > 0 && (
                <div>
                    <h3 className="mb-2 text-sm font-medium text-slate-800">Recent imports</h3>
                    <ul className="divide-y divide-slate-100">
                        {imports.map((record) => (
                            <li key={record.id} className="py-2 text-sm">
                                <div className="flex items-start justify-between gap-3">
                                    <span className="min-w-0 break-all text-slate-800">{record.original_filename}</span>
                                    <div className="flex shrink-0 items-center gap-2">
                                        <span className={record.status === 'failed' ? 'text-red-700' : 'text-slate-600'}>
                                            {{ completed: 'Imported', failed: 'Failed', processing: 'Processing' }[record.status]}
                                        </span>
                                        {record.status === 'failed' && (
                                            <button type="button" className={secondaryButtonClass}
                                                aria-label={`Dismiss failed import ${record.original_filename}`}
                                                disabled={dismissing === record.id}
                                                onClick={() => dismissImport(record.id)}>
                                                {dismissing === record.id ? 'Closing…' : 'Close'}
                                            </button>
                                        )}
                                    </div>
                                </div>
                                {record.error && <p className="mt-1 text-xs text-red-700">{record.error}</p>}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </section>
    );
}
