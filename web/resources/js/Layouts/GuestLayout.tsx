import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';

type Props = {
    title: string;
    children: ReactNode;
};

export default function GuestLayout({ title, children }: Props) {
    return (
        <div className="flex min-h-screen flex-col items-center justify-center bg-slate-100 px-4 py-12">
            <Head title={`${title} — CareerSift`} />

            <div className="mb-6 flex items-center gap-2.5">
                <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-600 font-bold text-white">
                    CS
                </span>
                <div>
                    <p className="text-lg font-semibold text-slate-900">CareerSift</p>
                    <p className="text-xs text-slate-500">Job discovery, sifted for you</p>
                </div>
            </div>

            <div className="w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                {children}
            </div>
        </div>
    );
}
