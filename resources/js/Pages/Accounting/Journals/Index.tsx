import { Head, Link, router } from '@inertiajs/react';
import { BookOpen, Plus, Upload } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { Pagination } from '@/Components/ui/Pagination';
import { ForeignAmount } from '@/Components/finance/ForeignAmount';
import { MoneyDisplay } from '@/Components/finance/MoneyDisplay';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { EmptyState } from '@/Components/ui/EmptyState';
import { ExportButton } from '@/Components/ui/ExportButton';
import { ImportModal } from '@/Components/ui/ImportModal';
import { FilterPanel } from '@/Components/ui/FilterPanel';
import { Input } from '@/Components/ui/Input';
import { Select } from '@/Components/ui/Select';
import { Table } from '@/Components/ui/Table';
import type { JournalEntry, Paginated } from '@/types/finance';
import { formatDate } from '@/utils/finance';

interface AuthorOption {
    id: number;
    name: string;
}

interface Props {
    entries: Paginated<JournalEntry>;
    filters: { source_type?: string; created_by?: string; from?: string; to?: string; search?: string };
    authorOptions: AuthorOption[];
    viewingAllTenants: boolean;
    importTenants: { id: number; name: string }[];
}

const SOURCE_TYPES = [
    { value: 'invoice', label: 'Invoice' },
    { value: 'credit_note', label: 'Credit Note' },
    { value: 'received_payment', label: 'Received Payment' },
    { value: 'booking', label: 'Booking' },
    { value: 'donation', label: 'Donation' },
    { value: 'expense', label: 'Expense' },
    { value: 'payroll', label: 'Payroll' },
    { value: 'manual', label: 'Manual' },
    { value: 'recurring', label: 'Recurring' },
    { value: 'depreciation', label: 'Depreciation' },
    { value: 'revaluation', label: 'Currency Revaluation' },
    { value: 'opening_balance', label: 'Opening Balance' },
    { value: 'reversal', label: 'Reversal' },
];

function entryTotal(entry: JournalEntry): number {
    return entry.lines.reduce((sum, line) => sum + parseFloat(line.debit), 0);
}

export default function JournalsIndex({ entries, filters, authorOptions, viewingAllTenants, importTenants }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [importOpen, setImportOpen] = useState(false);

    function runSearch(e: FormEvent) {
        e.preventDefault();
        router.get(route('journals.index'), { ...filters, search }, { preserveState: true });
    }

    function runFilters(next: Partial<Props['filters']>) {
        router.get(route('journals.index'), { ...filters, search, ...next }, { preserveState: true });
    }

    function clearFilters() {
        setSearch('');
        router.get(route('journals.index'), {}, { preserveState: true });
    }

    return (
        <>
            <Head title="Journal Entries" />

            <PageHeader
                title="Journal Entries"
                subtitle={
                    viewingAllTenants
                        ? 'Every service’s posted transactions, combined. Switch into a service to post or view one.'
                        : 'Every posted transaction in the general ledger.'
                }
                action={
                    (
                        <div className="d-flex gap-2">
                            <Button variant="outline" leadingIcon={<Upload size={16} />} onClick={() => setImportOpen(true)}>
                                Import from Excel
                            </Button>
                            {!viewingAllTenants && <ExportButton href={route('journals.export', filters)} />}
                            <Link href={route('journals.create')}>
                                <Button leadingIcon={<Plus size={16} />}>New Entry</Button>
                            </Link>
                        </div>
                    )
                }
            />

            <Card padded={false}>
                <div className="p-3" style={{ borderBottom: '1px solid var(--af-border)' }}>
                    <FilterPanel
                        active={Boolean(
                            filters.source_type || filters.created_by || filters.from || filters.to || filters.search,
                        )}
                    >
                    <form onSubmit={runSearch} className="af-filter-bar">
                        <Input
                            placeholder="Search description, reference or receipt number…"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            style={{ maxWidth: '240px' }}
                        />
                        <Select
                            value={filters.source_type ?? ''}
                            onChange={(e) => runFilters({ source_type: e.target.value || undefined })}
                            style={{ maxWidth: '170px' }}
                        >
                            <option value="">All sources</option>
                            {SOURCE_TYPES.map((s) => (
                                <option key={s.value} value={s.value}>
                                    {s.label}
                                </option>
                            ))}
                        </Select>
                        <Select
                            value={filters.created_by ?? ''}
                            onChange={(e) => runFilters({ created_by: e.target.value || undefined })}
                            style={{ maxWidth: '170px' }}
                        >
                            <option value="">All authors</option>
                            {authorOptions.map((author) => (
                                <option key={author.id} value={author.id}>
                                    {author.name}
                                </option>
                            ))}
                        </Select>
                        <Input
                            type="date"
                            label="From"
                            help="The first day to include. Only entries dated on or after this day are counted."
                            value={filters.from ?? ''}
                            onChange={(e) => runFilters({ from: e.target.value || undefined })}
                        />
                        <Input
                            type="date"
                            label="To"
                            help="The last day to include. Only entries dated on or before this day are counted."
                            value={filters.to ?? ''}
                            onChange={(e) => runFilters({ to: e.target.value || undefined })}
                        />
                        <Button type="submit" variant="outline">
                            Search
                        </Button>
                        {(filters.source_type || filters.created_by || filters.from || filters.to || filters.search) && (
                            <Button type="button" variant="ghost" onClick={clearFilters}>
                                Clear
                            </Button>
                        )}
                    </form>
                    </FilterPanel>
                </div>

                {entries.data.length === 0 ? (
                    <EmptyState
                        icon={<BookOpen size={20} />}
                        title="No journal entries yet"
                        description="Post your first manual journal entry to see it here."
                        action={
                            (
                                <Link href={route('journals.create')}>
                                    <Button>New Entry</Button>
                                </Link>
                            )
                        }
                    />
                ) : (
                    <Table cards>
                        <Table.Head>
                            <Table.HeadCell className="ps-3">Date</Table.HeadCell>
                            <Table.HeadCell>Description</Table.HeadCell>
                            <Table.HeadCell>Reference</Table.HeadCell>
                            <Table.HeadCell>Receipt no.</Table.HeadCell>
                            <Table.HeadCell>Source</Table.HeadCell>
                            {viewingAllTenants && <Table.HeadCell>Service</Table.HeadCell>}
                            <Table.HeadCell>Currency / rate</Table.HeadCell>
                            <Table.HeadCell className="text-end pe-3">Amount</Table.HeadCell>
                        </Table.Head>
                        <tbody>
                            {entries.data.map((entry) => (
                                <Table.Row
                                    key={entry.id}
                                    style={{ cursor: 'pointer' }}
                                    onClick={() => router.get(route('journals.show', entry.id))}
                                >
                                    <Table.Cell className="ps-3" label="Date">{formatDate(entry.date)}</Table.Cell>
                                    <Table.Cell label="Description">{entry.description}</Table.Cell>
                                    <Table.Cell label="Reference">{entry.reference ?? '—'}</Table.Cell>
                                    <Table.Cell label="Receipt no.">{entry.receipt_number ?? '—'}</Table.Cell>
                                    <Table.Cell label="Source">
                                        <Badge variant="neutral">{entry.source_type}</Badge>
                                    </Table.Cell>
                                    {viewingAllTenants && <Table.Cell label="Service">{entry.tenant_name}</Table.Cell>}
                                    <Table.Cell label="Currency / rate">
                                        {entry.lines.some((line) => line.currency)
                                            ? entry.lines
                                                  .filter((line) => line.currency)
                                                  .map((line) => (
                                                      <div key={line.id}>
                                                          <ForeignAmount amount={line.foreign_amount!} currency={line.currency!} rate={line.exchange_rate!} />
                                                      </div>
                                                  ))
                                            : '—'}
                                    </Table.Cell>
                                    <Table.Cell className="text-end pe-3" label="Amount">
                                        <MoneyDisplay amount={entryTotal(entry)} />
                                    </Table.Cell>
                                </Table.Row>
                            ))}
                        </tbody>
                    </Table>
                )}

                <Pagination page={entries} noun="entries" />
            </Card>

            <ImportModal
                open={importOpen}
                onClose={() => setImportOpen(false)}
                action={route('journals.import')}
                templateHref={route('journals.import-template')}
                tenants={viewingAllTenants ? importTenants : undefined}
                requiredColumns={['entry', 'date', 'description', 'account_code', 'debit', 'credit', 'cost_center']}
                optionalColumns={['reference', 'line_description', 'exchange_rate']}
                notes={[
                    'One row per journal line. Rows with the same entry value form one journal entry.',
                    'date, description and reference must match on every row of an entry; each entry must balance.',
                    'Each line has either a debit or a credit. If any entry is invalid, nothing is posted.',
                    'For a foreign-currency account (for example USD), enter the amount in that currency and fill exchange_rate.',
                ]}
            />
        </>
    );
}
