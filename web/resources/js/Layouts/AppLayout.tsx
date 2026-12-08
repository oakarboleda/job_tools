import { Head, Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { SharedProps } from '../types';

const NAV_ITEMS = [
    { href: '/jobs', label: 'Job Feed' },
    { href: '/tracker', label: 'Tracker' },
    { href: '/profile', label: 'Profile' },
    { href: '/resumes', label: 'Résumés' },
    { href: '/boards', label: 'ATS Boards' },
    { href: '/runs', label: 'Scrape Monitor' },
    { href: '/settings', label: 'Filters' },
];

type Props = {
    title: string;
    children: ReactNode;
};

export default function AppLayout({ title, children }: Props) {
    const { props, url } = usePage<SharedProps>();
    const currentPath = url.split('?')[0];

    return (
        <div className="min-h-screen">
            <Head title={`${title} — CareerSift`} />

            <header className="sticky top-0 z-20 border-b border-slate-200 bg-white/90 backdrop-blur">
                <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-4 py-3">
                    <div className="flex items-center gap-6">
                        <Link href="/jobs" className="flex items-center gap-2 font-semibold text-slate-900">
                            <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-600 text-sm font-bold text-white">
                                CS
                            </span>
                            CareerSift
                        </Link>
                        <nav className="flex flex-wrap gap-1 text-sm">
                            {NAV_ITEMS.map((item) => {
                                const active = currentPath === item.href || currentPath.startsWith(`${item.href}/`);

                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        className={
                                            active
                                                ? 'rounded-md bg-indigo-50 px-3 py-1.5 font-medium text-indigo-700'
                                                : 'rounded-md px-3 py-1.5 text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                                        }
                                    >
                                        {item.label}
                                    </Link>
                                );
                            })}
                            <a
                                href="/horizon"
                                target="_blank"
                                rel="noreferrer"
                                className="rounded-md px-3 py-1.5 text-slate-600 hover:bg-slate-100 hover:text-slate-900"
                            >
                                Horizon ↗
                            </a>
                        </nav>
                    </div>

                    <div className="flex items-center gap-3 text-sm">
                        {props.auth.user && (
                            <span className="hidden text-slate-500 sm:inline">{props.auth.user.name}</span>
                        )}
                        <button
                            type="button"
                            onClick={() => router.post('/logout')}
                            className="cursor-pointer rounded-md border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                        >
                            Log out
                        </button>
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-7xl px-4 py-6">
                {props.flash.success && (
                    <div className="mb-6 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                        {props.flash.success}
                    </div>
                )}

                {children}
            </main>
        </div>
    );
}
