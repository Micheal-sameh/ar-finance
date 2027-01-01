import { Head, router } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import { Icon } from '@/Components/layout/Icon';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Pagination } from '@/Components/ui/Pagination';
import type { CreditNote, Paginated } from '@/types/finance';
import { formatDate, formatMoney } from '@/utils/finance';

interface Props {
    creditNotes: Paginated<CreditNote>;
    filters: { from?: string; to?: string; search?: string };
    viewingAllTenants: boolean;
}

export default function CreditNotesIndex({ creditNotes, filters, viewingAllTenants }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');

    function runFilters(next: Partial<Props['filters']>) {
        router.get(route('credit-notes.index'), { ...filters, search, ...next }, { preserveState: true });
    }

    function runSearch(event: FormEvent) {
        event.preventDefault();
        runFilters({});
    }

    return (
        <>
            <Head title="Credit Notes" />

            <PageHeader
                title="Credit Notes"
                subtitle={viewingAllTenants ? 'Every service’s credit notes, combined.' : 'Amounts taken back from sent invoices. Issue one from the invoice itself.'}
            />

            <article className="card list-card">
                <form className="list-toolbar" onSubmit={runSearch}>
                    <div className="table-search">
                        <Icon name="search" />
                        <input placeholder="Search by number, invoice or customer..." value={search} onChange={(event) => setSearch(event.target.value)} />
                    </div>
                    <input type="date" aria-label="From" value={filters.from ?? ''} onChange={(event) => runFilters({ from: event.target.value || undefined })} />
                    <input type="date" aria-label="To" value={filters.to ?? ''} onChange={(event) => runFilters({ to: event.target.value || undefined })} />
                </form>

                <div className="table-wrap invoice-table">
                    <table className="af-table-cards">
                        <thead>
                            <tr>
                                <th>CREDIT NOTE</th>
                                <th>CUSTOMER</th>
                                {viewingAllTenants && <th>TENANT</th>}
                                <th>INVOICE</th>
                                <th>DATE</th>
                                <th className="align-right">AMOUNT</th>
                            </tr>
                        </thead>
                        <tbody>
                            {creditNotes.data.length === 0 && (
                                <tr>
                                    <td colSpan={6} data-label="">
                                        No credit notes found. Open a sent invoice to credit it.
                                    </td>
                                </tr>
                            )}
                            {creditNotes.data.map((note) => (
                                <tr
                                    key={note.id}
                                    style={{ cursor: 'pointer' }}
                                    onClick={() => router.get(route('credit-notes.show', { creditNote: note.id, ...(viewingAllTenants ? { for_tenant: note.tenant_id } : {}) }))}
                                >
                                    <td data-label="Credit note">
                                        <b className="link">{note.credit_note_number}</b>
                                    </td>
                                    <td data-label="Customer">
                                        <b>{note.client?.name ?? '—'}</b>
                                    </td>
                                    {viewingAllTenants && <td data-label="Tenant">{note.tenant_name}</td>}
                                    <td data-label="Invoice">{note.invoice?.invoice_number}</td>
                                    <td data-label="Date">{formatDate(note.issue_date)}</td>
                                    <td className="align-right" data-label="Amount">
                                        <span className="money">{formatMoney(Number(note.total), note.currency)}</span>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <Pagination page={creditNotes} noun="credit notes" />
            </article>
        </>
    );
}
