import { usePoll } from '@inertiajs/react';
import { cardClass } from '../../Components/styles';
import AppLayout from '../../Layouts/AppLayout';
import Analytics, { type ResumeAnalytics } from './Analytics';
import Navigation from './Navigation';

export default function Metrics({ analytics }: { analytics: ResumeAnalytics }) {
    usePoll(15000, { only: ['analytics'] });

    const total = analytics.pipeline.reduce((sum, stage) => sum + stage.count, 0);
    const maxCount = Math.max(1, ...analytics.pipeline.map((stage) => stage.count));
    return (
        <AppLayout title="Résumé metrics">
            <Navigation active="/resumes/metrics" />
            <div className="space-y-5">
                <section className={`${cardClass} space-y-4 p-5`} aria-labelledby="tracker-pipeline">
                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                        <h2 id="tracker-pipeline" className="font-semibold text-slate-900">Tracker pipeline</h2>
                        <p className="text-xs text-slate-500">{total} tracked positions · Current status</p>
                    </div>
                    {total === 0 ? (
                        <p className="text-sm text-slate-600">No tracked positions yet.</p>
                    ) : (
                        <dl className="grid grid-cols-[auto_1fr_auto] items-center gap-x-4 gap-y-2 text-sm">
                            {analytics.pipeline.map((stage) => (
                                <div key={stage.status} className="col-span-3 grid grid-cols-subgrid items-center">
                                    <dt className="text-slate-700">{stage.label}</dt>
                                    <dd className="col-span-2 grid grid-cols-subgrid items-center">
                                        <span className="h-2.5 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                                            <span className="block h-full rounded-full bg-indigo-600"
                                                style={{ width: `${stage.count / maxCount * 100}%` }} />
                                        </span>
                                        <span className="text-right font-medium tabular-nums text-slate-900">{stage.count}</span>
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    )}
                </section>
                <Analytics analytics={analytics} />
            </div>
        </AppLayout>
    );
}
