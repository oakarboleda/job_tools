import { Link } from '@inertiajs/react';
import { secondaryButtonClass } from '../../Components/styles';

const tabs = [
    { href: '/resumes', label: 'Generated résumés' },
    { href: '/resumes/metrics', label: 'Metrics' },
];

export default function Navigation({ active }: { active: string }) {
    return (
        <header className="mb-6 space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-xl font-semibold text-slate-900">Résumés</h1>
                <div className="flex flex-wrap gap-2">
                    <Link href="/jobs" className={secondaryButtonClass}>Job Feed</Link>
                    <Link href="/tracker" className={secondaryButtonClass}>Tracker</Link>
                </div>
            </div>
            <nav aria-label="Résumés navigation" className="flex gap-5 border-b border-slate-200">
                {tabs.map(({ href, label }) => (
                    <Link key={href} href={href} aria-current={active === href ? 'page' : undefined}
                        className={`border-b-2 pb-2 text-sm font-medium ${active === href
                            ? 'border-indigo-600 text-indigo-700'
                            : 'border-transparent text-slate-600 hover:text-slate-900'}`}>
                        {label}
                    </Link>
                ))}
            </nav>
        </header>
    );
}
