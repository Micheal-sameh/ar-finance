import { Link } from '@inertiajs/react';

interface PaginationProps {
    page: {
        current_page: number;
        per_page: number;
        total: number;
        links: { url: string | null; label: string; active: boolean }[];
    };
    /** What the rows are, for the "Showing 1–25 of 40 …" line. */
    noun: string;
}

/** The count line and page buttons under a server-paginated list. */
export function Pagination({ page, noun }: PaginationProps) {
    if (page.total === 0) {
        return null;
    }

    return (
        <div className="pagination">
            <span>
                Showing {(page.current_page - 1) * page.per_page + 1}–{Math.min(page.current_page * page.per_page, page.total)} of {page.total}{' '}
                {noun}
            </span>
            <div>
                {page.links.map((link, index) => (
                    <Link key={index} href={link.url ?? '#'} preserveState className={`${link.active ? 'active' : ''} ${link.url ? '' : 'disabled'}`}>
                        <span dangerouslySetInnerHTML={{ __html: link.label }} />
                    </Link>
                ))}
            </div>
        </div>
    );
}
