import { useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { cardClass, primaryButtonClass } from '../../Components/styles';
import AppLayout from '../../Layouts/AppLayout';
import type { SharedProps } from '../../types';

type Props = {
    redirectUri: string;
    appUrl: string;
};

export default function Connect({ redirectUri, appUrl }: Props) {
    const { flash } = usePage<SharedProps & { flash: { success: string | null; extension_token?: string | null } }>().props;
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
                    Issue a personal access token for the CareerSift Chrome extension. Tokens can be revoked from the
                    extension Sign out action.
                </p>
            </header>

            <form onSubmit={submit} className={`${cardClass} max-w-xl space-y-4 p-5`}>
                <p className="text-sm text-slate-600">API base: {appUrl}/api/v1</p>
                {redirectUri && (
                    <p className="break-all text-xs text-slate-500">Redirect URI: {redirectUri}</p>
                )}
                <button type="submit" className={primaryButtonClass} disabled={form.processing}>
                    Authorize extension
                </button>
            </form>

            {flash.extension_token && (
                <div className={`${cardClass} mt-4 max-w-xl space-y-2 p-5`}>
                    <p className="text-sm font-medium text-slate-800">Paste this token into the extension:</p>
                    <code className="block break-all rounded bg-slate-100 p-3 text-xs">{flash.extension_token}</code>
                </div>
            )}
        </AppLayout>
    );
}
