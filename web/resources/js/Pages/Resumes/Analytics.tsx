import { cardClass } from '../../Components/styles';

export type ResumeAnalytics = {
    pipeline: { status: string; label: string; count: number }[];
    generated: number;
    positions: number;
    selectedBullets: number;
    averageBulletScore: number | null;
    daily: { date: string; generated: number; applied: number; completed: number; failed: number; processing: number }[];
};

type Metric = Exclude<keyof ResumeAnalytics['daily'][number], 'date'>;

const series = {
    generated: { label: 'Résumés generated', color: 'bg-indigo-600' },
    applied: { label: 'Applications submitted', color: 'bg-teal-600' },
    completed: { label: 'Completed', color: 'bg-emerald-600' },
    failed: { label: 'Failed', color: 'bg-rose-500' },
    processing: { label: 'Processing', color: 'bg-amber-500' },
} satisfies Record<Metric, { label: string; color: string }>;

const dayFormat = new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric', timeZone: 'UTC' });

function DailyChart({ title, days, metrics }: { title: string; days: ResumeAnalytics['daily']; metrics: Metric[] }) {
    const peak = Math.max(0, ...days.flatMap((day) => metrics.map((metric) => day[metric])));
    const step = Math.max(1, Math.ceil(peak / 4));
    const scale = [step * 4, step * 3, step * 2, step, 0];

    return (
        <figure className="min-w-0 rounded-xl border border-slate-200 p-4">
            <figcaption className="font-semibold text-slate-900">{title}</figcaption>
            <ul className="mb-4 mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600">
                {metrics.map((metric) => (
                    <li key={metric} className="flex items-center gap-1.5">
                        <span className={`size-2.5 rounded-sm ${series[metric].color}`} aria-hidden="true" />
                        {series[metric].label}
                    </li>
                ))}
            </ul>
            <div className="overflow-x-auto" aria-hidden="true">
                <div className="min-w-[340px] pt-2">
                    <div className="relative h-40 pl-8">
                        <div className="pointer-events-none absolute inset-y-0 left-0 right-0 flex flex-col justify-between">
                            {scale.map((tick) => (
                                <div key={tick} className="flex h-0 items-center gap-2 text-xs tabular-nums text-slate-500">
                                    <span className="w-6 shrink-0 text-right">{tick}</span>
                                    <span className="w-full border-t border-slate-200" />
                                </div>
                            ))}
                        </div>
                        <div className="relative flex h-full">
                            {days.map((day) => (
                                <div key={day.date} className="flex min-w-0 flex-1 items-end justify-center gap-px px-0.5 hover:bg-slate-50"
                                    title={`${dayFormat.format(new Date(day.date))} · ${metrics.map((metric) => `${series[metric].label}: ${day[metric]}`).join(' · ')}`}>
                                    {metrics.map((metric) => (
                                        <span key={metric} className={`w-full max-w-3 rounded-t-sm ${series[metric].color}`}
                                            style={{ height: `${day[metric] / scale[0] * 100}%` }} />
                                    ))}
                                </div>
                            ))}
                        </div>
                    </div>
                    <div className="mt-2 flex pl-8 text-xs text-slate-500">
                        {days.map((day, index) => (
                            <span key={day.date} className="min-w-0 flex-1 whitespace-nowrap text-center">
                                {index % 4 === 0 || index === days.length - 1 ? dayFormat.format(new Date(day.date)) : ''}
                            </span>
                        ))}
                    </div>
                </div>
            </div>
        </figure>
    );
}

export default function Analytics({ analytics }: { analytics: ResumeAnalytics }) {
    const totals = analytics.daily.reduce((total, day) => ({
        completed: total.completed + day.completed,
        failed: total.failed + day.failed,
        processing: total.processing + day.processing,
    }), { completed: 0, failed: 0, processing: 0 });
    const finished = totals.completed + totals.failed;
    const successRate = finished > 0 ? `${Math.round((totals.completed / finished) * 100)}%` : '—';
    const applied = analytics.daily.reduce((count, day) => count + day.applied, 0);
    const hasActivity = analytics.generated + applied + finished + totals.processing > 0;

    return (
        <section className={`${cardClass} space-y-4 p-5`} aria-labelledby="resume-analytics">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="resume-analytics" className="font-semibold text-slate-900">Résumé activity</h2>
                <p className="text-xs text-slate-500">Last 14 days · Central time</p>
            </div>
            <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div className="rounded-lg bg-slate-50 p-3">
                    <dt className="text-sm text-slate-600">Résumés generated</dt>
                    <dd className="font-semibold tabular-nums">{analytics.generated}</dd>
                    <dd className="text-xs text-slate-500">{analytics.positions} distinct positions</dd>
                </div>
                <div className="rounded-lg bg-slate-50 p-3">
                    <dt className="text-sm text-slate-600">Selected bullets</dt>
                    <dd className="font-semibold tabular-nums">{analytics.selectedBullets}</dd>
                </div>
                <div className="rounded-lg bg-slate-50 p-3">
                    <dt className="text-sm text-slate-600">Average bullet score</dt>
                    <dd className="font-semibold tabular-nums">{analytics.averageBulletScore?.toFixed(2) ?? '—'}</dd>
                </div>
                <div className="rounded-lg bg-slate-50 p-3">
                    <dt className="text-sm text-slate-600">Import success rate</dt>
                    <dd className="font-semibold tabular-nums">{successRate}</dd>
                    <dd className="text-xs text-slate-500">
                        {totals.completed} completed · {totals.failed} failed
                        {totals.processing > 0 && ` · ${totals.processing} processing`}
                    </dd>
                </div>
            </dl>

            {hasActivity ? (
                <>
                    <div className="grid gap-4 lg:grid-cols-2">
                        <DailyChart title="Job search activity" days={analytics.daily} metrics={['applied', 'generated']} />
                        <DailyChart title="Import outcomes" days={analytics.daily}
                            metrics={totals.processing > 0 ? ['completed', 'failed', 'processing'] : ['completed', 'failed']} />
                    </div>
                    <details>
                        <summary className="cursor-pointer text-sm font-medium text-indigo-700">Daily activity</summary>
                        <div className="mt-2 overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <caption className="sr-only">Daily résumé generations and import outcomes</caption>
                                <thead className="border-b border-slate-200 text-slate-600">
                                    <tr>
                                        {['Date', 'Applications submitted', 'Generated', 'Imports completed', 'Imports failed', 'Imports processing'].map((heading) => (
                                            <th key={heading} scope="col" className="px-2 py-1.5 font-medium">{heading}</th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {[...analytics.daily].reverse().map((day) => (
                                        <tr key={day.date} className="tabular-nums">
                                            <th scope="row" className="whitespace-nowrap px-2 py-1.5 font-medium">
                                                <time dateTime={day.date}>{dayFormat.format(new Date(day.date))}</time>
                                            </th>
                                            <td className="px-2 py-1.5">{day.applied}</td>
                                            <td className="px-2 py-1.5">{day.generated}</td>
                                            <td className="px-2 py-1.5">{day.completed}</td>
                                            <td className="px-2 py-1.5">{day.failed}</td>
                                            <td className="px-2 py-1.5">{day.processing}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </details>
                </>
            ) : <p className="text-sm text-slate-600">No résumé activity in this period.</p>}
        </section>
    );
}
