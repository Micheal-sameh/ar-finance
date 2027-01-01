import { Head, Link, router } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FilterPanel } from '@/Components/ui/FilterPanel';
import { Input } from '@/Components/ui/Input';
import { Table } from '@/Components/ui/Table';

interface Row {
    tenant_id: number;
    tenant_name: string;
    base_currency: string;
    total_assets: number;
    total_liabilities: number;
    total_equity: number;
    is_balanced: boolean;
}

interface Props {
    rows: Row[];
    filters: { as_of: string };
}

function money(amount: number, currency: string) {
    return `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`;
}

// Services can keep their books in different currencies, which cannot be added together.
function totalsByCurrency(rows: Row[]) {
    const totals = new Map<string, Omit<Row, 'tenant_id' | 'tenant_name'>>();

    for (const row of rows) {
        const total = totals.get(row.base_currency);
        totals.set(row.base_currency, {
            base_currency: row.base_currency,
            total_assets: (total?.total_assets ?? 0) + row.total_assets,
            total_liabilities: (total?.total_liabilities ?? 0) + row.total_liabilities,
            total_equity: (total?.total_equity ?? 0) + row.total_equity,
            is_balanced: (total?.is_balanced ?? true) && row.is_balanced,
        });
    }

    return [...totals.values()];
}

export default function PlatformBalanceSheet({ rows, filters }: Props) {
    const [asOf, setAsOf] = useState(filters.as_of);

    function applyFilter(e: FormEvent) {
        e.preventDefault();
        router.get(route('platform.reports.balance-sheet'), { as_of: asOf }, { preserveState: true });
    }

    return (
        <>
            <Head title="Platform Balance Sheet" />

            <PageHeader title="Balance Sheet — All Services" subtitle="Each service's assets, liabilities and equity, compared side by side."
                action={
                    <Link href={route('platform.reports.balance-sheet.combined', { as_of: filters.as_of })}>
                        <Button variant="outline">View as balance sheet</Button>
                    </Link>
                }
            />

            <Card>
                <div className="mb-3">
                    <FilterPanel active={false}>
                        <form onSubmit={applyFilter} className="af-filter-bar">
                            <div style={{ maxWidth: '180px' }}>
                                <Input type="date" label="As of" help="Shows balances as they stood at the end of this day, counting everything posted up to and including it." value={asOf} onChange={(e) => setAsOf(e.target.value)} />
                            </div>
                            <Button type="submit" variant="outline">
                                Apply
                            </Button>
                        </form>
                    </FilterPanel>
                </div>

                <Table>
                    <Table.Head>
                        <Table.HeadCell className="ps-3">Service</Table.HeadCell>
                        <Table.HeadCell className="text-end">Total Assets</Table.HeadCell>
                        <Table.HeadCell className="text-end">Total Liabilities</Table.HeadCell>
                        <Table.HeadCell className="text-end">Total Equity</Table.HeadCell>
                        <Table.HeadCell className="text-end pe-3">Balanced</Table.HeadCell>
                    </Table.Head>
                    <tbody>
                        {rows.map((row) => (
                            <Table.Row key={row.tenant_id}>
                                <Table.Cell className="ps-3">
                                    <Link href={route('platform.reports.balance-sheet.show', { tenant: row.tenant_id, as_of: filters.as_of })}>{row.tenant_name}</Link>
                                </Table.Cell>
                                <Table.Cell className="text-end">{money(row.total_assets, row.base_currency)}</Table.Cell>
                                <Table.Cell className="text-end">{money(row.total_liabilities, row.base_currency)}</Table.Cell>
                                <Table.Cell className="text-end">{money(row.total_equity, row.base_currency)}</Table.Cell>
                                <Table.Cell className="text-end pe-3">
                                    <Badge variant={row.is_balanced ? 'success' : 'danger'}>{row.is_balanced ? 'Balanced' : 'Out of balance'}</Badge>
                                </Table.Cell>
                            </Table.Row>
                        ))}
                    </tbody>
                    <tfoot>
                        {totalsByCurrency(rows).map((total) => (
                            <Table.Row key={total.base_currency} className="fw-semibold">
                                <Table.Cell className="ps-3">Total ({total.base_currency})</Table.Cell>
                                <Table.Cell className="text-end">{money(total.total_assets, total.base_currency)}</Table.Cell>
                                <Table.Cell className="text-end">{money(total.total_liabilities, total.base_currency)}</Table.Cell>
                                <Table.Cell className="text-end">{money(total.total_equity, total.base_currency)}</Table.Cell>
                                <Table.Cell className="text-end pe-3">
                                    <Badge variant={total.is_balanced ? 'success' : 'danger'}>{total.is_balanced ? 'Balanced' : 'Out of balance'}</Badge>
                                </Table.Cell>
                            </Table.Row>
                        ))}
                    </tfoot>
                </Table>
            </Card>
        </>
    );
}
