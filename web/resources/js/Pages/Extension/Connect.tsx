import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { cardClass, primaryButtonClass } from '../../Components/styles';
import AppLayout from '../../Layouts/AppLayout';

type Props = {
    redirectUri: string;
    appUrl: string;
    user: { id: number; name: string; email: string };
};

export default function Connect({ redirectUri, appUrl, user }: Props) {
    const form = useForm({
        redirect_uri: redirectUri,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/extension/connect');
    };

    return (
        <AppLayout title="Connect extension">
            <header className="mb-6">
                <h1 className="text-xl font-semibold text-slate-900">Connect Chrome extension</h1>
                <p className="text-sm text-slate-500">
                    Authorize the companion as <strong>{user.email}</strong>. The extension receives a CareerSift API
                    token for this Laravel account only. Google Drive OAuth stays on CareerSift and is never sent to the
                    extension.
                </p>
            </header>

            <form onSubmit={submit} className={`${cardClass} max-w-xl space-y-4 p-5`}>
                <p className="text-sm text-slate-600">Signed in as {user.name} ({user.email})</p>
                <p className="text-sm text-slate-600">API base: {appUrl}/api/v1</p>
                {redirectUri ? (
                    <p className="break-all text-xs text-slate-500">Will return to: {redirectUri}</p>
                ) : (
                    <p className="text-sm text-amber-700">
                        Open this page from the extension Sign in button so the chrome.identity redirect URI is included.
                    </p>
                )}
                {form.errors.redirect_uri && <p className="text-sm text-red-600">{form.errors.redirect_uri}</p>}
                <button
                    type="submit"
                    className={primaryButtonClass}
                    disabled={form.processing || !redirectUri}
                >
                    Authorize as {user.email}
                </button>
            </form>
        </AppLayout>
    );
}
