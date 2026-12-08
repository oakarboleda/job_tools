import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { cardClass, inputClass, primaryButtonClass } from '../../Components/styles';
import ResumeHistory, { type SavedResume } from '../../Components/ResumeHistory';
import AppLayout from '../../Layouts/AppLayout';
import type { ContentLibrary } from '../../resume/library-types';
import LibraryEditor from './LibraryEditor';
import ResumeImport, { type ImportRecord } from './ResumeImport';

type ProfileForm = {
    firstName: string;
    lastName: string;
    email: string;
    phone: string;
    city: string;
    state: string;
    postalCode: string;
    country: string;
    linkedin: string;
    github: string;
    website: string;
};

type LibraryPayload = {
    [Section in keyof ContentLibrary]: { [Field in keyof ContentLibrary[Section][number]]: string }[];
};

type ProfileContact = { [Key in keyof ProfileForm]: string | null };

type Props = {
    profile: ProfileContact;
    library: ContentLibrary;
    libraryVersion: string;
    imports: ImportRecord[];
    documents: SavedResume[];
};

function contactValues(profile: ProfileContact): ProfileForm {
    return {
        firstName: profile.firstName ?? '',
        lastName: profile.lastName ?? '',
        email: profile.email ?? '',
        phone: profile.phone ?? '',
        city: profile.city ?? '',
        state: profile.state ?? '',
        postalCode: profile.postalCode ?? '',
        country: profile.country ?? '',
        linkedin: profile.linkedin ?? '',
        github: profile.github ?? '',
        website: profile.website ?? '',
    };
}

export default function Edit({ profile, library, libraryVersion, imports, documents }: Props) {
    const form = useForm<ProfileForm>(contactValues(profile));
    const [draft, setDraft] = useState<{ library: ContentLibrary; version: string } | null>(null);
    const [uploading, setUploading] = useState(false);
    const [savingLibrary, setSavingLibrary] = useState(false);
    const [libraryError, setLibraryError] = useState('');
    const [staleLibrary, setStaleLibrary] = useState(false);

    const saveLibrary = () => {
        if (!draft || uploading || savingLibrary || form.processing) return;

        setSavingLibrary(true);
        setLibraryError('');
        setStaleLibrary(false);
        const payload: LibraryPayload = draft.library;
        router.put('/profile/library', { library: payload, version: draft.version }, {
            preserveScroll: true,
            errorBag: 'profileLibrary',
            onSuccess: () => setDraft(null),
            onError: (errors) => {
                setStaleLibrary(Boolean(errors.library));
                setLibraryError(String(errors.library ?? Object.values(errors)[0] ?? 'The library could not be saved.'));
            },
            onNetworkError: () => { setLibraryError('The connection was interrupted. Try saving again.'); return false; },
            onHttpException: () => { setLibraryError('The server could not save the library.'); return false; },
            onFinish: () => setSavingLibrary(false),
        });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!uploading && !savingLibrary) form.put('/profile', { preserveScroll: true, errorBag: 'profileContact' });
    };

    const fields: { key: keyof ProfileForm; label: string }[] = [
        { key: 'firstName', label: 'First name' },
        { key: 'lastName', label: 'Last name' },
        { key: 'email', label: 'Email' },
        { key: 'phone', label: 'Phone' },
        { key: 'city', label: 'City' },
        { key: 'state', label: 'State' },
        { key: 'postalCode', label: 'Postal code' },
        { key: 'country', label: 'Country' },
        { key: 'linkedin', label: 'LinkedIn' },
        { key: 'github', label: 'GitHub' },
        { key: 'website', label: 'Website' },
    ];

    return (
        <AppLayout title="Profile">
            <header className="mb-6">
                <h1 className="text-xl font-semibold text-slate-900">Applicant profile</h1>
                <p className="text-sm text-slate-500">
                    Used by the Chrome extension autofill. Only these contact fields are exposed to the extension API.
                </p>
            </header>

            <div className="max-w-4xl space-y-5">
                <form onSubmit={submit} className={`${cardClass} space-y-4 p-5`}>
                    <h2 className="text-base font-semibold text-slate-900">Contact details</h2>
                    <fieldset disabled={uploading || form.processing || savingLibrary} className="grid gap-4 sm:grid-cols-2">
                        {fields.map((field) => (
                            <label key={field.key} className="block text-sm">
                                <span className="mb-1 block font-medium text-slate-700">{field.label}</span>
                                <input
                                    className={inputClass}
                                    value={form.data[field.key]}
                                    onChange={(event) => form.setData(field.key, event.target.value)}
                                />
                                {form.errors[field.key] && <span className="mt-1 block text-xs text-red-700">{form.errors[field.key]}</span>}
                            </label>
                        ))}
                    </fieldset>
                    <button type="submit" className={primaryButtonClass} disabled={form.processing || uploading || savingLibrary}>
                        Save profile
                    </button>
                </form>
                <ResumeImport imports={imports} disabled={Boolean(draft) || form.isDirty || form.processing || savingLibrary}
                    busy={uploading} onBusy={setUploading} onImported={(value) => {
                        const updated = contactValues(value as ProfileContact);
                        form.setData(updated);
                        form.setDefaults(updated);
                    }} />
                <LibraryEditor library={draft?.library ?? library} dirty={Boolean(draft)} saving={savingLibrary}
                    disabled={uploading || savingLibrary || form.processing}
                    change={(updated) => setDraft({ library: updated, version: draft?.version ?? libraryVersion })}
                    save={saveLibrary} error={libraryError}
                    reload={staleLibrary ? () => {
                        router.reload({ only: ['library', 'libraryVersion'], onSuccess: () => {
                            setDraft(null);
                            setLibraryError('');
                            setStaleLibrary(false);
                        } });
                    } : undefined} />
                <ResumeHistory documents={documents} />
            </div>
        </AppLayout>
    );
}
