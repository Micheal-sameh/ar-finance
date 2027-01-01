import { Head, Link, router, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import { Icon } from '@/Components/layout/Icon';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Badge } from '@/Components/ui/Badge';
import { Pagination } from '@/Components/ui/Pagination';
import type { Paginated, Quotation, QuotationStatus } from '@/types/finance';
import { formatDate, formatMoney, quotationStatusLabel, quotationStatusVariant } from '@/utils/finance';

interface Props {
    quotations: Paginated<Quotation>;
    filters: { status?: string; from?: string; to?: string; search?: string };
    statusCounts: Partial<Record<QuotationStatus, number>>;
    viewingAllTenants: boolean;
}

const TABS: (QuotationStatus | '')[] = ['', 'draft', 'sent', 'accepted', 'declined', 'converted'];

export default function QuotationsIndex({ quotations, filters, statusCounts, viewingAllTenants }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const { auth } = usePage<{ auth: { permissions: string[] } }>().props;
    const total = Object.values(statusCounts).reduce((sum, count) => sum + Number(count), 0);

    function runFilters(next: Partial<Props['filters']>) {
        router.get(route('quotations.index'), { ...filters, search, ...next }, { preserveState: true });
    }

    function runSearch(event: FormEvent) {
        event.preventDefault();
        runFilters({});
    }

    return (
        <>
            <Head title="Quotations" />

            <PageHeader
                title="Quotations"
                subtitle={viewingAllTenants ? 'Every service’s quotations, combined.' : 'Offers to customers. Nothing here posts to the ledger.'}
                action={
                    auth.permissions.includes('invoices.create') && (
                        <Link href={route('quotations.create')} className="button primary">
                            <Icon name="plus" size={17} />
                            New quotation
                        </Link>
                    )
                }
            />

            <div className="tabs">
                {TABS.map((tab) => (
                    <Link
                        key={tab}
                        href={route('quotations.index', { ...filters, status: tab || undefined })}
                        preserveState
                        className={(filters.status ?? '') === tab ? 'active' : ''}
                    >
                        {tab === '' ? 'All' : quotationStatusLabel(tab)}
                        <span>{tab === '' ? total : (statusCounts[tab] ?? 0)}</span>
                    </Link>
                ))}
            </div>

            <article className="card list-card">
                <form className="list-toolbar" onSubmit={runSearch}>
                    <div className="table-search">
                        <Icon name="search" />
                        <input placeholder="Search by quotation or customer..." value={search} onChange={(event) => setSearch(event.target.value)} />
                    </div>
                    <input type="date" aria-label="From" value={filters.from ?? ''} onChange={(event) => runFilters({ from: event.target.value || undefined })} />
                    <input type="date" aria-label="To" value={filters.to ?? ''} onChange={(event) => runFilters({ to: event.target.value || undefined })} />
                </form>

                <div className="table-wrap invoice-table">
                    <table className="af-table-cards">
                        <thead>
                            <tr>
                                <th>QUOTATION</th>
                                <th>CUSTOMER</th>
                                {viewingAllTenants && <th>TENANT</th>}
                                <th>ISSUED</th>
                                <th>VALID UNTIL</th>
                                <th className="align-right">AMOUNT</th>
                                <th>STATUS</th>
                            </tr>
                        </thead>
                        <tbody>
                            {quotations.data.length === 0 && (
                                <tr>
                                    <td colSpan={7} data-label="">
                                        No quotations found.
                                    </td>
                                </tr>
                            )}
                            {quotations.data.map((quotation) => (
                                <tr
                                    key={quotation.id}
                                    style={{ cursor: 'pointer' }}
                                    onClick={() => router.get(route('quotations.show', { quotation: quotation.id, ...(viewingAllTenants ? { for_tenant: quotation.tenant_id } : {}) }))}
                                >
                                    <td data-label="Quotation">
                                        <b className="link">{quotation.quotation_number}</b>
                                    </td>
                                    <td data-label="Customer">
                                        <b>{quotation.client?.name ?? '—'}</b>
                                    </td>
                                    {viewingAllTenants && <td data-label="Tenant">{quotation.tenant_name}</td>}
                                    <td data-label="Issued">{formatDate(quotation.issue_date)}</td>
                                    <td data-label="Valid until">{formatDate(quotation.valid_until)}</td>
                                    <td className="align-right" data-label="Amount">
                                        <span className="money">{formatMoney(quotation.total ?? 0, quotation.currency)}</span>
                                    </td>
                                    <td data-label="Status">
                                        <Badge variant={quotationStatusVariant(quotation.status)}>{quotationStatusLabel(quotation.status)}</Badge>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <Pagination page={quotations} noun="quotations" />
            </article>
        </>
    );
}
