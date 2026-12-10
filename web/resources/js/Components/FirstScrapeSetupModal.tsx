import { router } from '@inertiajs/react';
import { primaryButtonClass, secondaryButtonClass } from './styles';

type Props = {
    open: boolean;
    onDismiss: () => void;
};

export default function FirstScrapeSetupModal({ open, onDismiss }: Props) {
    if (!open) {
        return null;
    }

    return (
        <div
            className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="first-scrape-title"
            aria-describedby="first-scrape-desc"
        >
            <div className="w-full max-w-lg rounded-xl border border-slate-200 bg-white p-6 shadow-xl">
                <h2 id="first-scrape-title" className="text-lg font-semibold text-slate-900">
                    Set up your first ATS scrape
                </h2>
                <p id="first-scrape-desc" className="mt-2 text-sm text-slate-600">
                    Before we search active boards for you, review your Scraper Filter. Add the keywords, location, and
                    work arrangement you want, then hit Submit to scrape. Regular users get this one-time kickoff;
                    afterward CareerSift continues with the daily schedule.
                </p>
                <div className="mt-6 flex flex-wrap justify-end gap-2">
                    <button type="button" className={secondaryButtonClass} onClick={onDismiss}>
                        Later
                    </button>
                    <button
                        type="button"
                        className={primaryButtonClass}
                        onClick={() => {
                            onDismiss();
                            router.visit('/settings');
                        }}
                    >
                        Go to Scraper Filter
                    </button>
                </div>
            </div>
        </div>
    );
}
