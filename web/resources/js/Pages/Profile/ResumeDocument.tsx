import { Link } from '@inertiajs/react';
import { secondaryButtonClass } from '../../Components/styles';
import type { EmploymentRow } from '../../resume/library-types';

type Snapshot = {
    title: string;
    contact: Record<string, string | null>;
    bullets: { id: string; text: string; employment: Pick<EmploymentRow, 'employerId' | 'company' | 'originalTitle' | 'start' | 'end'> }[];
};

export default function ResumeDocument({ snapshot }: { snapshot: Snapshot }) {
    const contact = snapshot.contact;
    const groups = new Map<string, Snapshot['bullets']>();
    for (const bullet of snapshot.bullets) {
        const id = bullet.employment.employerId;
        const group = groups.get(id) ?? [];
        group.push(bullet);
        groups.set(id, group);
    }

    return (
        <main className="mx-auto max-w-3xl px-6 py-8 text-slate-900 print:m-0 print:max-w-none print:p-0 print:text-black">
            <nav className="mb-8 flex justify-between print:hidden">
                <Link href="/profile" className={secondaryButtonClass}>Back to Profile</Link>
                <button type="button" className={secondaryButtonClass} onClick={() => window.print()}>Print or save PDF</button>
            </nav>
            <header className="border-b border-slate-300 pb-4">
                <h1 className="text-3xl font-semibold">{[contact.firstName, contact.lastName].filter(Boolean).join(' ') || snapshot.title}</h1>
                {(contact.firstName || contact.lastName) && <p className="mt-1 font-medium">{snapshot.title}</p>}
                <p className="mt-2 text-sm">
                    {[contact.email, contact.phone, [contact.city, contact.state].filter(Boolean).join(', '), contact.website, contact.linkedin]
                        .filter(Boolean).join(' · ')}
                </p>
            </header>
            <section className="mt-5">
                <h2 className="mb-4 text-lg font-semibold">Experience</h2>
                {[...groups.values()].map((bullets) => {
                    const role = bullets[0].employment;
                    return (
                        <div key={role.employerId} className="mb-4">
                            <h3 className="font-semibold">{[role.originalTitle, role.company].filter(Boolean).join(' · ')}</h3>
                            <p className="text-sm">{[role.start, role.end].filter(Boolean).join(' – ')}</p>
                            <ul className="mt-1 list-disc space-y-1 pl-5 text-sm">
                                {bullets.map((bullet) => <li key={bullet.id}>{bullet.text}</li>)}
                            </ul>
                        </div>
                    );
                })}
            </section>
        </main>
    );
}
