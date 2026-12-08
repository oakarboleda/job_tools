import { Link } from '@inertiajs/react';
import ResumeHistory, { type SavedResume } from '../../Components/ResumeHistory';
import { secondaryButtonClass } from '../../Components/styles';
import AppLayout from '../../Layouts/AppLayout';

export default function Index({ documents }: { documents: SavedResume[] }) {
    return (
        <AppLayout title="Résumés">
            <header className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-xl font-semibold text-slate-900">Résumés</h1>
                <div className="flex flex-wrap gap-2">
                    <Link href="/jobs" className={secondaryButtonClass}>Job Feed</Link>
                    <Link href="/tracker" className={secondaryButtonClass}>Tracker</Link>
                    <Link href="/resumes/settings" className={secondaryButtonClass}>Résumé settings</Link>
                </div>
            </header>
            <ResumeHistory documents={documents} />
        </AppLayout>
    );
}
