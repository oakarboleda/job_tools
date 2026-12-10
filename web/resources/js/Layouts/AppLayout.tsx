import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, type ReactNode } from 'react';
import type { SharedProps } from '../types';

const NAV_ITEMS = [
    { href: '/jobs', label: 'Job Feed' },
    { href: '/tracker', label: 'Tracker' },
    { href: '/resumes', label: 'Résumés' },
    { href: '/boards', label: 'ATS Boards' },
    { href: '/runs', label: 'Scrape Monitor', adminOnly: true },
    { href: '/settings', label: 'Scraper Filter' },
];

const ACCOUNT_ITEMS = [
    { href: '/profile', label: 'Profile' },
    { href: '/resumes/settings', label: 'Résumé settings' },
];

type Props = {
    title: string;
    children: ReactNode;
};

export default function AppLayout({ title, children }: Props) {
    const { props, url } = usePage<SharedProps>();
    const currentPath = url.split('?')[0];
    const account = useRef<HTMLDetailsElement>(null);
    const user = props.auth.user;

    useEffect(() => {
        function closeOnOutsideClick(event: PointerEvent) {
            const menu = account.current;
            if (menu?.open && event.target instanceof Node && !menu.contains(event.target)) {
                menu.open = false;
            }
        }

        document.addEventListener('pointerdown', closeOnOutsideClick);
        return () => document.removeEventListener('pointerdown', closeOnOutsideClick);
    }, []);

    return (
        <div className="min-h-screen">
            <Head title={`${title} — CareerSift`} />

            <header className="sticky top-0 z-20 border-b border-slate-200 bg-white/90 backdrop-blur">
                <div className="mx-auto grid max-w-7xl grid-cols-[auto_minmax(0,1fr)] items-center gap-x-4 gap-y-2 px-4 py-3 lg:grid-cols-[auto_minmax(0,1fr)_auto]">
                    <Link href="/jobs" className="col-start-1 row-start-1 flex items-center gap-2 font-semibold text-slate-900">
                        <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-600 text-sm font-bold text-white">
                            CS
                        </span>
                        CareerSift
                    </Link>
                    <nav aria-label="Main navigation" className="col-span-2 row-start-2 flex flex-wrap gap-1 text-sm lg:col-span-1 lg:col-start-2 lg:row-start-1">
                        {NAV_ITEMS.filter((item) => !item.adminOnly || user?.is_admin).map((item) => {
                            const active = currentPath === item.href || currentPath.startsWith(`${item.href}/`);
                            return (
                                <Link key={item.href} href={item.href}
                                    className={active
                                        ? 'rounded-md bg-indigo-50 px-3 py-1.5 font-medium text-indigo-700'
                                        : 'rounded-md px-3 py-1.5 text-slate-600 hover:bg-slate-100 hover:text-slate-900'}>
                                    {item.label}
                                </Link>
                            );
                        })}
                        {props.auth.can?.viewHorizon && (
                            <a href="/horizon" target="_blank" rel="noreferrer"
                                className="rounded-md px-3 py-1.5 text-slate-600 hover:bg-slate-100 hover:text-slate-900">
                                Horizon ↗
                            </a>
                        )}
                    </nav>
                    {user && (
                        <details ref={account} className="group relative col-start-2 row-start-1 min-w-0 justify-self-end lg:col-start-3"
                            onKeyDown={(event) => {
                                if (event.key === 'Escape' && event.currentTarget.open) {
                                    event.currentTarget.open = false;
                                    event.currentTarget.querySelector('summary')?.focus();
                                }
                            }}>
                            <summary className="flex min-w-0 cursor-pointer list-none items-center gap-2 rounded-md px-2 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-indigo-600 [&::-webkit-details-marker]:hidden">
                                <span className="min-w-0 max-w-36 truncate sm:max-w-52">{user.name || 'Account'}</span>
                                <span className="size-2 shrink-0 rotate-45 border-r border-b border-slate-500 group-open:-translate-y-0.5 group-open:rotate-225" aria-hidden="true" />
                            </summary>
                            <div className="absolute right-0 top-full z-30 mt-2 w-56 max-w-[85vw] rounded-lg border border-slate-200 bg-white p-1.5 shadow-lg">
                                <p className="break-words border-b border-slate-100 px-2.5 py-2 text-xs text-slate-500">{user.email}</p>
                                <nav aria-label="Account navigation" className="py-1">
                                    {ACCOUNT_ITEMS.map(({ href, label }) => (
                                        <Link key={href} href={href}
                                            aria-current={currentPath === href ? 'page' : undefined}
                                            onClick={() => { if (account.current) account.current.open = false; }}
                                            className={`block rounded-md px-2.5 py-2 text-sm ${currentPath === href
                                                ? 'bg-indigo-50 font-medium text-indigo-700'
                                                : 'text-slate-700 hover:bg-slate-100'}`}>
                                            {label}
                                        </Link>
                                    ))}
                                </nav>
                                <div className="border-t border-slate-100 pt-1">
                                    <button type="button" onClick={() => router.post('/logout')}
                                        className="w-full cursor-pointer rounded-md px-2.5 py-2 text-left text-sm text-slate-700 hover:bg-slate-100">
                                        Log out
                                    </button>
                                </div>
                            </div>
                        </details>
                    )}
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
