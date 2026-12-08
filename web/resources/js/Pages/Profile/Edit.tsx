import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { cardClass, inputClass, primaryButtonClass } from '../../Components/styles';
import AppLayout from '../../Layouts/AppLayout';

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

type Props = {
    profile: ProfileForm;
};

export default function Edit({ profile }: Props) {
    const form = useForm<ProfileForm>({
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
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put('/profile', { preserveScroll: true });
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

            <form onSubmit={submit} className={`${cardClass} max-w-3xl space-y-4 p-5`}>
                <div className="grid gap-4 sm:grid-cols-2">
                    {fields.map((field) => (
                        <label key={field.key} className="block text-sm">
                            <span className="mb-1 block font-medium text-slate-700">{field.label}</span>
                            <input
                                className={inputClass}
                                value={form.data[field.key]}
                                onChange={(event) => form.setData(field.key, event.target.value)}
                            />
                        </label>
                    ))}
                </div>
                <button type="submit" className={primaryButtonClass} disabled={form.processing}>
                    Save profile
                </button>
            </form>
        </AppLayout>
    );
}
