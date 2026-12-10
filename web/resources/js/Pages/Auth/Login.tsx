import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import GuestLayout from '../../Layouts/GuestLayout';
import { inputClass, primaryButtonClass } from '../../Components/styles';

type LoginForm = {
    email: string;
    password: string;
    remember: boolean;
};

export default function Login() {
    const form = useForm<LoginForm>({
        email: '',
        password: '',
        remember: true,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/login', {
            onFinish: () => form.reset('password'),
        });
    };

    return (
        <GuestLayout title="Log in">
            <h1 className="mb-1 text-xl font-semibold text-slate-900">Log in</h1>
            <p className="mb-6 text-sm text-slate-500">Sign in to review your job feed.</p>

            <form onSubmit={submit} className="space-y-4">
                <div>
                    <label htmlFor="email" className="mb-1 block text-sm font-medium text-slate-700">
                        Email
                    </label>
                    <input
                        id="email"
                        type="email"
                        autoComplete="username"
                        className={inputClass}
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                        required
                        autoFocus
                    />
                    {form.errors.email && <p className="mt-1 text-sm text-red-600">{form.errors.email}</p>}
                </div>

                <div>
                    <label htmlFor="password" className="mb-1 block text-sm font-medium text-slate-700">
                        Password
                    </label>
                    <input
                        id="password"
                        type="password"
                        autoComplete="current-password"
                        className={inputClass}
                        value={form.data.password}
                        onChange={(e) => form.setData('password', e.target.value)}
                        required
                    />
                    {form.errors.password && <p className="mt-1 text-sm text-red-600">{form.errors.password}</p>}
                </div>

                <label className="flex items-center gap-2 text-sm text-slate-600">
                    <input
                        type="checkbox"
                        className="rounded border-slate-300"
                        checked={form.data.remember}
                        onChange={(e) => form.setData('remember', e.target.checked)}
                    />
                    Remember me
                </label>

                <button type="submit" className={`${primaryButtonClass} w-full`} disabled={form.processing}>
                    {form.processing ? 'Signing in…' : 'Log in'}
                </button>
            </form>

            <div className="mt-6 space-y-1 rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600">
                <p className="font-medium text-slate-700">Seeded accounts</p>
                <p>Admin (Horizon): <code>admin@example.com</code> / <code>roswell</code></p>
                <p>Test (no Horizon): <code>test@example.com</code> / <code>roswell</code></p>
            </div>

            <p className="mt-6 text-center text-sm text-slate-500">
                New here?{' '}
                <Link href="/register" className="font-medium text-indigo-600 hover:text-indigo-500">
                    Create an account
                </Link>
            </p>
        </GuestLayout>
    );
}
