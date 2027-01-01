import { Head, Link, router } from '@inertiajs/react';
import { Plus, Receipt } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { Pagination } from '@/Components/ui/Pagination';
import { MoneyDisplay } from '@/Components/finance/MoneyDisplay';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { EmptyState } from '@/Components/ui/EmptyState';
import { ExportButton } from '@/Components/ui/ExportButton';
import { FilterPanel } from '@/Components/ui/FilterPanel';
import { Input } from '@/Components/ui/Input';
import { Select } from '@/Components/ui/Select';
import { Table } from '@/Components/ui/Table';
import type { Expense, Paginated } from '@/types/finance';
import { expenseStatusVariant, formatDate } from '@/utils/finance';

interface Props {
    expenses: Paginated<Expense>;
    filters: { status?: string; from?: string; to?: string; search?: string };
    viewingAllTenants: boolean;
}

const EXPENSE_STATUSES = [
    { value: 'pending', label: 'Pending' },
    { value: 'approved', label: 'Approved' },
    { value: 'paid', label: 'Paid' },
];

export default function ExpensesIndex({ expenses, filters, viewingAllTenants }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');

    function runSearch(e: FormEvent) {
        e.preventDefault();
        router.get(route('expenses.index'), { ...filters, search }, { preserveState: true });
    }

    function runFilters(next: Partial<Props['filters']>) {
        router.get(route('expenses.index'), { ...filters, search, ...next }, { preserveState: true });
    }

    function clearFilters() {
        setSearch('');
        router.get(route('expenses.index'), {}, { preserveState: true });
    }

    return (
        <>
            <Head title="Expenses" />

            <PageHeader
                title="Expenses"
                subtitle={
                    viewingAllTenants
                        ? 'Every service’s expenses, combined.'
                        : 'Spend recorded against the business.'
                }
                action={
                    (
                        <div className="d-flex gap-2">
                            {!viewingAllTenants && <ExportButton href={route('expenses.export', filters)} />}
                            <Link href={route('expenses.create')}>
                                <Button leadingIcon={<Plus size={16} />}>New Expense</Button>
                            </Link>
                        </div>
                    )
                }
            />

            <Card padded={false}>
                <div className="p-3" style={{ borderBottom: '1px solid var(--af-border)' }}>
                    <FilterPanel active={Boolean(filters.status || filters.from || filters.to || filters.search)}>
                        <form onSubmit={runSearch} className="d-flex flex-column gap-2">
                            <Input
                                placeholder="Search description…"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                style={{ maxWidth: '320px' }}
                            />
                            <div className="d-grid gap-2" style={{ gridTemplateColumns: 'repeat(auto-fit, minmax(140px, 1fr))' }}>
                                <Select
                                    label="Status"
                                    help="Pending expenses are waiting for approval. Approved ones are waiting to be paid. Paid ones are finished."
                                    value={filters.status ?? ''}
                                    onChange={(e) => runFilters({ status: e.target.value || undefined })}
                                >
                                    <option value="">All statuses</option>
                                    {EXPENSE_STATUSES.map((s) => (
                                        <option key={s.value} value={s.value}>
                                            {s.label}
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
                            </div>
                            <div className="d-flex gap-2">
                                <Button type="submit" variant="outline">
                                    Search
                                </Button>
                                {(filters.status || filters.from || filters.to || filters.search) && (
                                    <Button type="button" variant="ghost" onClick={clearFilters}>
                                        Clear
                                    </Button>
                                )}
                            </div>
                        </form>
                    </FilterPanel>
                </div>

                {expenses.data.length === 0 ? (
                    <EmptyState
                        icon={<Receipt size={20} />}
                        title="No expenses yet"
                        description="Record your first expense."
                        action={
                            (
                                <Link href={route('expenses.create')}>
                                    <Button>New Expense</Button>
                                </Link>
                            )
                        }
                    />
                ) : (
                    <Table cards>
                        <Table.Head>
                            <Table.HeadCell className="ps-3">Date</Table.HeadCell>
                            <Table.HeadCell>Description</Table.HeadCell>
                            <Table.HeadCell>Category</Table.HeadCell>
                            <Table.HeadCell>Vendor</Table.HeadCell>
                            <Table.HeadCell>Status</Table.HeadCell>
                            {viewingAllTenants && <Table.HeadCell>Service</Table.HeadCell>}
                            <Table.HeadCell className="text-end pe-3">Amount</Table.HeadCell>
                        </Table.Head>
                        <tbody>
                            {expenses.data.map((expense) => (
                                <Table.Row
                                    key={expense.id}
                                    style={{ cursor: 'pointer' }}
                                    onClick={() => router.get(route('expenses.show', expense.id))}
                                >
                                    <Table.Cell className="ps-3" label="Date">{formatDate(expense.date)}</Table.Cell>
                                    <Table.Cell label="Description">{expense.description}</Table.Cell>
                                    <Table.Cell label="Category">{expense.account?.name ?? '—'}</Table.Cell>
                                    <Table.Cell label="Vendor">{expense.vendor?.name ?? '—'}</Table.Cell>
                                    <Table.Cell label="Status">
                                        <Badge variant={expenseStatusVariant(expense.status)}>{expense.status}</Badge>
                                    </Table.Cell>
                                    {viewingAllTenants && <Table.Cell label="Service">{expense.tenant_name}</Table.Cell>}
                                    <Table.Cell className="text-end pe-3" label="Amount">
                                        <MoneyDisplay amount={expense.amount} />
                                    </Table.Cell>
                                </Table.Row>
                            ))}
                        </tbody>
                    </Table>
                )}

                <Pagination page={expenses} noun="expenses" />
            </Card>
        </>
    );
}
