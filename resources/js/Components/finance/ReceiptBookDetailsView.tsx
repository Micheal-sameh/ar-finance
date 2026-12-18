import { Head, Link, router } from '@inertiajs/react';
import { BookOpen, CalendarCheck, CheckCircle2, Hash, Percent, Circle } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { MoneyDisplay } from '@/Components/finance/MoneyDisplay';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { EmptyState } from '@/Components/ui/EmptyState';
import { FilterPanel } from '@/Components/ui/FilterPanel';
import { Input } from '@/Components/ui/Input';
import { Select } from '@/Components/ui/Select';
import { StatCard } from '@/Components/ui/StatCard';
import { Table } from '@/Components/ui/Table';
import type { ReceiptBookDetails } from '@/types/finance';
import { formatDate } from '@/utils/finance';

interface Props extends ReceiptBookDetails {
    /** Where this book's page lives, for the filter and paging links. */
    showRoute: string;
    backRoute: string;
    /** Make each entry number a link to the journal entry. */
    linkEntries: boolean;
}

/**
 * One receipt book in detail: a usage summary, then every serial in its range
 * with whether a journal entry used it (the entry's receipt number equals the
 * serial) and which entry — filterable by status, text and date.
 */
export function ReceiptBookDetailsView({ book, summary, rows, matching, page, last_page, filters, showRoute, backRoute, linkEntries }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const active = Boolean(filters.status || filters.search || filters.from || filters.to);

    function go(next: Record<string, string | number | null | undefined>) {
        const params = { ...filters, search: search || null, page: null, ...next };
        const clean = Object.fromEntries(Object.entries(params).filter(([, value]) => value !== null && value !== undefined && value !== ''));

        router.get(showRoute, clean, { preserveScroll: true, preserveState: true });
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        go({});
    }

    function clear() {
        setSearch('');
        router.get(showRoute, {}, { preserveState: true });
    }

    return (
        <>
            <Head title={`Receipt Book ${book.book_number}`} />

            <PageHeader
                title={`Receipt Book ${book.book_number}`}
                subtitle={`${book.tenant_name} · serials ${book.serial_from} – ${book.serial_to}`}
                action={
                    <Link href={backRoute}>
                        <Button variant="outline">Back to receipt books</Button>
                    </Link>
                }
            />

            <div className="row g-3 mb-3">
                <div className="col-6 col-lg-3">
                    <StatCard label="Papers in the book" value={String(summary.total)} sub={`${book.serial_from} – ${book.serial_to}`} icon={<BookOpen size={18} />} />
                </div>
                <div className="col-6 col-lg-3">
                    <StatCard label="Used" value={String(summary.used)} sub={`${summary.percent_used}% of the book`} icon={<CheckCircle2 size={18} />} color="success" />
                </div>
                <div className="col-6 col-lg-3">
                    <StatCard label="Unused" value={String(summary.unused)} sub={summary.next_unused !== null ? `Next free serial: ${summary.next_unused}` : 'The book is fully used'} icon={<Circle size={18} />} color="warning" />
                </div>
                <div className="col-6 col-lg-3">
                    <StatCard label="Last used" value={summary.last_used_date ? formatDate(summary.last_used_date) : '—'} sub={summary.reused > 0 ? `${summary.reused} serial${summary.reused === 1 ? '' : 's'} used more than once` : 'No serial used twice'} icon={<CalendarCheck size={18} />} color={summary.reused > 0 ? 'danger' : 'primary'} />
                </div>
            </div>

            <Card className="mb-3">
                <div className="d-flex justify-content-between mb-2" style={{ fontSize: '12px', color: 'var(--af-label)' }}>
                    <span>
                        <Percent size={12} /> Book usage
                    </span>
                    <span>
                        {summary.used} of {summary.total} used
                    </span>
                </div>
                <div style={{ height: '10px', borderRadius: '999px', backgroundColor: 'var(--af-border)', overflow: 'hidden' }} role="progressbar" aria-valuenow={summary.percent_used} aria-valuemin={0} aria-valuemax={100}>
                    <div style={{ width: `${summary.percent_used}%`, height: '100%', backgroundColor: 'var(--af-primary)' }} />
                </div>
            </Card>

            <Card padded={false}>
                <div className="p-3" style={{ borderBottom: '1px solid var(--af-border)' }}>
                    <FilterPanel active={active}>
                        <form onSubmit={submit} className="af-filter-bar">
                            <Input
                                placeholder="Search serial, reference or description…"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                style={{ maxWidth: '260px' }}
                                help="Type a serial number, or part of the reference or description of the journal entry that used it."
                            />
                            <Select value={filters.status ?? ''} onChange={(e) => go({ status: e.target.value || null })} style={{ maxWidth: '170px' }}>
                                <option value="">All serials</option>
                                <option value="used">Used</option>
                                <option value="unused">Unused</option>
                            </Select>
                            <Input
                                type="date"
                                label="Used from"
                                help="Only serials used on journal entries dated on or after this day."
                                value={filters.from ?? ''}
                                onChange={(e) => go({ from: e.target.value || null })}
                            />
                            <Input
                                type="date"
                                label="Used to"
                                help="Only serials used on journal entries dated on or before this day."
                                value={filters.to ?? ''}
                                onChange={(e) => go({ to: e.target.value || null })}
                            />
                            <Button type="submit" variant="outline">
                                Search
                            </Button>
                            {active && (
                                <Button type="button" variant="ghost" onClick={clear}>
                                    Clear
                                </Button>
                            )}
                        </form>
                    </FilterPanel>
                </div>

                {rows.length === 0 ? (
                    <EmptyState icon={<Hash size={20} />} title="No serials match these filters" description="Change or clear the filters to see more." />
                ) : (
                    <Table cards>
                        <Table.Head>
                            <Table.HeadCell className="ps-3">Serial</Table.HeadCell>
                            <Table.HeadCell>Status</Table.HeadCell>
                            <Table.HeadCell>Journal entry</Table.HeadCell>
                            <Table.HeadCell>Journal reference</Table.HeadCell>
                            <Table.HeadCell>Date</Table.HeadCell>
                            <Table.HeadCell>Posted by</Table.HeadCell>
                            <Table.HeadCell className="text-end pe-3">Amount</Table.HeadCell>
                        </Table.Head>
                        <tbody>
                            {rows.map((row) => (
                                <Table.Row key={row.serial}>
                                    <Table.Cell className="ps-3" label="Serial">
                                        {row.serial}
                                    </Table.Cell>
                                    <Table.Cell label="Status">
                                        <Badge variant={row.used ? 'success' : 'neutral'}>{row.used ? 'Used' : 'Unused'}</Badge>
                                    </Table.Cell>
                                    <Table.Cell label="Journal entry">
                                        {row.entries.length === 0
                                            ? '—'
                                            : row.entries.map((entry) => (
                                                  <div key={entry.id}>
                                                      {linkEntries ? <Link href={route('journals.show', entry.id)}>#{entry.id}</Link> : `#${entry.id}`} · {entry.description}
                                                  </div>
                                              ))}
                                    </Table.Cell>
                                    <Table.Cell label="Journal reference">{row.entries.length === 0 ? '—' : row.entries.map((entry) => <div key={entry.id}>{entry.reference ?? '—'}</div>)}</Table.Cell>
                                    <Table.Cell label="Date">{row.entries.length === 0 ? '—' : row.entries.map((entry) => <div key={entry.id}>{formatDate(entry.date)}</div>)}</Table.Cell>
                                    <Table.Cell label="Posted by">{row.entries.length === 0 ? '—' : row.entries.map((entry) => <div key={entry.id}>{entry.posted_by ?? '—'}</div>)}</Table.Cell>
                                    <Table.Cell className="text-end pe-3" label="Amount">
                                        {row.entries.length === 0 ? '—' : row.entries.map((entry) => <div key={entry.id}><MoneyDisplay amount={entry.amount} /></div>)}
                                    </Table.Cell>
                                </Table.Row>
                            ))}
                        </tbody>
                    </Table>
                )}
            </Card>

            <div className="d-flex align-items-center justify-content-between mt-3" style={{ fontSize: '13px', color: 'var(--af-label)' }}>
                <span>
                    Showing {rows.length} of {matching} serial{matching === 1 ? '' : 's'}
                </span>
                {last_page > 1 && (
                    <span className="d-flex align-items-center gap-3">
                        <Button size="sm" variant="outline" disabled={page <= 1} onClick={() => go({ page: page - 1 })}>
                            Previous
                        </Button>
                        <span>
                            Page {page} of {last_page}
                        </span>
                        <Button size="sm" variant="outline" disabled={page >= last_page} onClick={() => go({ page: page + 1 })}>
                            Next
                        </Button>
                    </span>
                )}
            </div>
        </>
    );
}
