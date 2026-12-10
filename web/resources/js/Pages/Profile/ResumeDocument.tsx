import { Head, Link } from '@inertiajs/react';
import { primaryButtonClass, secondaryButtonClass } from '../../Components/styles';

type Props = {
    title: string;
    advertisedTitle?: string | null;
    downloadUrl: string;
    documentHtml: string;
};

export default function ResumeDocument({ title, advertisedTitle, downloadUrl, documentHtml }: Props) {
    return (
        <main className="mx-auto max-w-3xl px-6 py-8 text-slate-900">
            <Head title={`Résumé · ${title}`} />
            <nav className="mb-8 flex flex-wrap items-center justify-between gap-3">
                <Link href="/resumes" className={secondaryButtonClass}>Back to Résumés</Link>
                <div className="flex flex-wrap items-center gap-2">
                    {advertisedTitle && (
                        <p className="text-sm text-slate-500">For: {advertisedTitle}</p>
                    )}
                    <a href={downloadUrl} className={primaryButtonClass}>
                        Download DOCX
                    </a>
                </div>
            </nav>
            <p className="mb-4 text-sm text-slate-500">
                Preview below. Download the DOCX for ATS uploads — not a PDF.
            </p>
            <div dangerouslySetInnerHTML={{ __html: documentHtml }} />
        </main>
    );
}
