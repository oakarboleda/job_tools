import { Head, Link } from '@inertiajs/react';
import { secondaryButtonClass } from '../../Components/styles';

export default function ResumeDocument({ title, documentHtml }: { title: string; documentHtml: string }) {
    return (
        <main className="mx-auto max-w-3xl px-6 py-8 text-slate-900 print:m-0 print:max-w-none print:p-0 print:text-black">
            <Head title={`Résumé · ${title}`} />
            <nav className="mb-8 flex justify-between print:hidden">
                <Link href="/resumes" className={secondaryButtonClass}>Back to Résumés</Link>
                <button type="button" className={secondaryButtonClass} onClick={() => window.print()}>Print or save PDF</button>
            </nav>
            <div dangerouslySetInnerHTML={{ __html: documentHtml }} />
        </main>
    );
}
