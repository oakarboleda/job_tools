import { Link } from '@inertiajs/react';
import type { Paginated } from '../types';
import { secondaryButtonClass } from './styles';

type Props = {
    paginator: Pick<
        Paginated<unknown>,
        'current_page' | 'last_page' | 'total' | 'from' | 'to' | 'prev_page_url' | 'next_page_url'
    >;
};

export default function Pagination({ paginator }: Props) {
    if (paginator.last_page <= 1) {
        return null;
    }

    return (
        <nav className="flex items-center justify-between gap-4 text-sm text-slate-600">
            <span>
                {paginator.from}–{paginator.to} of {paginator.total}
            </span>
            <div className="flex items-center gap-2">
                {paginator.prev_page_url ? (
                    <Link href={paginator.prev_page_url} preserveScroll className={secondaryButtonClass}>
                        Previous
                    </Link>
                ) : (
                    <span className={secondaryButtonClass}>Previous</span>
                )}
                <span className="px-2 text-xs text-slate-500">
                    Page {paginator.current_page} of {paginator.last_page}
                </span>
                {paginator.next_page_url ? (
                    <Link href={paginator.next_page_url} preserveScroll className={secondaryButtonClass}>
                        Next
                    </Link>
                ) : (
                    <span className={secondaryButtonClass}>Next</span>
                )}
            </div>
        </nav>
    );
}
