import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { cardClass, inputClass, primaryButtonClass, secondaryButtonClass } from '../../Components/styles';
import AppLayout from '../../Layouts/AppLayout';

type SettingsForm = {
    spreadsheetId: string;
    spreadsheetName: string;
    templateDocId: string;
    templateDocName: string;
    defaultOutputFolderId: string;
    defaultOutputFolderName: string;
    sourceFolderId: string;
    sourceFolderName: string;
};

type DriveItem = { id: string; name: string; mimeType?: string };

type Props = {
    settings: SettingsForm;
    googleConnected: boolean;
    googleEmail: string | null;
    googleConfigured: boolean;
};

export default function Edit({ settings, googleConnected, googleEmail, googleConfigured }: Props) {
    const form = useForm<SettingsForm>({
        spreadsheetId: settings.spreadsheetId ?? '',
        spreadsheetName: settings.spreadsheetName ?? '',
        templateDocId: settings.templateDocId ?? '',
        templateDocName: settings.templateDocName ?? '',
        defaultOutputFolderId: settings.defaultOutputFolderId ?? '',
        defaultOutputFolderName: settings.defaultOutputFolderName ?? '',
        sourceFolderId: settings.sourceFolderId ?? '',
        sourceFolderName: settings.sourceFolderName ?? '',
    });

    const [parentId, setParentId] = useState('root');
    const [items, setItems] = useState<DriveItem[]>([]);
    const [pickerError, setPickerError] = useState<string | null>(null);
    const [pickerMode, setPickerMode] = useState<'spreadsheet' | 'template' | 'defaultFolder' | 'sourceFolder' | null>(
        null,
    );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put('/resumes/settings', { preserveScroll: true });
    };

    const loadChildren = async (nextParent: string, mimeType?: string) => {
        setPickerError(null);
        const params = new URLSearchParams({ parentId: nextParent });
        const endpoint = mimeType ? '/google/drive/files' : '/google/drive/folders';
        if (mimeType) {
            params.set('mimeType', mimeType);
        }
        const response = await fetch(`${endpoint}?${params.toString()}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        const payload = await response.json();
        if (!response.ok) {
            setPickerError(payload.message ?? 'Could not list Drive items.');
            return;
        }
        setParentId(nextParent);
        setItems(payload.items ?? []);
    };

    const openPicker = async (mode: NonNullable<typeof pickerMode>) => {
        setPickerMode(mode);
        if (mode === 'spreadsheet') {
            await loadChildren('root', 'application/vnd.google-apps.spreadsheet');
        } else if (mode === 'template') {
            await loadChildren('root', 'application/vnd.google-apps.document');
        } else {
            await loadChildren('root');
        }
    };

    const chooseItem = (item: DriveItem) => {
        if (!pickerMode) {
            return;
        }
        if (pickerMode === 'spreadsheet') {
            form.setData({
                ...form.data,
                spreadsheetId: item.id,
                spreadsheetName: item.name,
            });
        } else if (pickerMode === 'template') {
            form.setData({
                ...form.data,
                templateDocId: item.id,
                templateDocName: item.name,
            });
        } else if (pickerMode === 'defaultFolder') {
            form.setData({
                ...form.data,
                defaultOutputFolderId: item.id,
                defaultOutputFolderName: item.name,
            });
        } else {
            form.setData({
                ...form.data,
                sourceFolderId: item.id,
                sourceFolderName: item.name,
            });
        }
        setPickerMode(null);
    };

    return (
        <AppLayout title="Résumé settings">
            <header className="mb-6">
                <h1 className="text-xl font-semibold text-slate-900">Résumé settings</h1>
                <p className="text-sm text-slate-500">
                    Connect Google Drive and choose the content library spreadsheet, Docs template, and output folders.
                    Credentials stay on the server.
                </p>
            </header>

            <div className="mb-6 flex flex-wrap items-center gap-3">
                {googleConnected ? (
                    <>
                        <p className="text-sm text-slate-600">Connected as {googleEmail}</p>
                        <button type="button" className={secondaryButtonClass} onClick={() => router.post('/google/disconnect')}>
                            Disconnect
                        </button>
                    </>
                ) : (
                    <button
                        type="button"
                        className={primaryButtonClass}
                        disabled={!googleConfigured}
                        onClick={() => {
                            window.location.href = '/google/redirect';
                        }}
                    >
                        Connect Google Drive
                    </button>
                )}
                {!googleConfigured && (
                    <p className="text-sm text-amber-700">
                        Add GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET to the local .env to enable OAuth.
                    </p>
                )}
            </div>

            <form onSubmit={submit} className={`${cardClass} max-w-3xl space-y-4 p-5`}>
                {(
                    [
                        ['spreadsheet', 'Content library spreadsheet', form.data.spreadsheetName, form.data.spreadsheetId],
                        ['template', 'Master Docs template', form.data.templateDocName, form.data.templateDocId],
                        [
                            'defaultFolder',
                            'Default generated-resumes folder',
                            form.data.defaultOutputFolderName,
                            form.data.defaultOutputFolderId,
                        ],
                        ['sourceFolder', 'Source folder (optional)', form.data.sourceFolderName, form.data.sourceFolderId],
                    ] as const
                ).map(([mode, label, name, id]) => (
                    <div key={mode} className="space-y-2">
                        <div className="flex items-center justify-between gap-3">
                            <div>
                                <p className="text-sm font-medium text-slate-700">{label}</p>
                                <p className="text-xs text-slate-500">{name || 'Not chosen'} {id ? `(${id})` : ''}</p>
                            </div>
                            <button
                                type="button"
                                className={secondaryButtonClass}
                                disabled={!googleConnected}
                                onClick={() => openPicker(mode)}
                            >
                                Choose from Drive
                            </button>
                        </div>
                    </div>
                ))}

                <button type="submit" className={primaryButtonClass} disabled={form.processing}>
                    Save résumé settings
                </button>
            </form>

            {pickerMode && (
                <div className={`${cardClass} mt-6 max-w-3xl p-5`}>
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="text-sm font-semibold text-slate-900">Drive picker</h2>
                        <button type="button" className={secondaryButtonClass} onClick={() => setPickerMode(null)}>
                            Close
                        </button>
                    </div>
                    {pickerError && <p className="mb-2 text-sm text-red-600">{pickerError}</p>}
                    <div className="mb-3 flex gap-2">
                        <button type="button" className={secondaryButtonClass} onClick={() => loadChildren('root')}>
                            My Drive
                        </button>
                        <span className="text-xs text-slate-500 self-center">Parent: {parentId}</span>
                    </div>
                    <ul className="divide-y divide-slate-100">
                        {items.map((item) => (
                            <li key={item.id} className="flex items-center justify-between gap-3 py-2 text-sm">
                                <span>{item.name}</span>
                                <div className="flex gap-2">
                                    {item.mimeType === 'application/vnd.google-apps.folder' && (
                                        <button
                                            type="button"
                                            className={secondaryButtonClass}
                                            onClick={() =>
                                                loadChildren(
                                                    item.id,
                                                    pickerMode === 'spreadsheet'
                                                        ? 'application/vnd.google-apps.spreadsheet'
                                                        : pickerMode === 'template'
                                                          ? 'application/vnd.google-apps.document'
                                                          : undefined,
                                                )
                                            }
                                        >
                                            Open
                                        </button>
                                    )}
                                    <button type="button" className={primaryButtonClass} onClick={() => chooseItem(item)}>
                                        Use
                                    </button>
                                </div>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </AppLayout>
    );
}
