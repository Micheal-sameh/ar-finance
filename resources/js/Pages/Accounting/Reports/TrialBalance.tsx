import { Head, router } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import { AmountLink } from '@/Components/finance/AmountLink';
import { BalanceCheck } from '@/Components/finance/BalanceCheck';
import { MoneyDisplay } from '@/Components/finance/MoneyDisplay';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { ExportButton } from '@/Components/ui/ExportButton';
import { FilterPanel } from '@/Components/ui/FilterPanel';
import { Input } from '@/Components/ui/Input';
import { Table } from '@/Components/ui/Table';
import type { TrialBalanceReport } from '@/types/finance';

interface Props {
    report: TrialBalanceReport;
    filters: { from: string | null; to: string | null };
}

export default function TrialBalance({ report, filters }: Props) {
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');

    function applyFilter(e: FormEvent) {
        e.preventDefault();
        router.get(route('reports.trial-balance'), { from, to }, { preserveState: true });
    }

    return (
        <>
            <Head title="Trial Balance" />

            <PageHeader
                title="Trial Balance"
                subtitle="Every posted account balance, derived from the general ledger."
                action={<ExportButton label="Download PDF" href={route('reports.trial-balance.pdf', filters)} target="_blank" />}
            />

            <Card>
                <div className="d-flex align-items-start justify-content-between flex-wrap gap-2 mb-2">
                    <FilterPanel active={Boolean(filters.from || filters.to)}>
                        <form onSubmit={applyFilter} className="af-filter-bar">
                            <div style={{ maxWidth: '180px' }}>
                                <Input type="date" label="From" help="The first day to include. Only entries dated on or after this day are counted." value={from} onChange={(e) => setFrom(e.target.value)} />
                            </div>
                            <div style={{ maxWidth: '180px' }}>
                                <Input type="date" label="To" help="The last day to include. Only entries dated on or before this day are counted." value={to} onChange={(e) => setTo(e.target.value)} />
                            </div>
                            <Button type="submit" variant="outline">
                                Apply
                            </Button>
                        </form>
                    </FilterPanel>
                    <BalanceCheck totalDebit={report.total_debit} totalCredit={report.total_credit} />
                </div>

                <Table cards>
                    <Table.Head>
                        <Table.HeadCell className="ps-3">Code</Table.HeadCell>
                        <Table.HeadCell>Account</Table.HeadCell>
                        <Table.HeadCell>Type</Table.HeadCell>
                        <Table.HeadCell className="text-end">Opening Debit</Table.HeadCell>
                        <Table.HeadCell className="text-end">Opening Credit</Table.HeadCell>
                        <Table.HeadCell className="text-end">Debit</Table.HeadCell>
                        <Table.HeadCell className="text-end">Credit</Table.HeadCell>
                        <Table.HeadCell className="text-end">Closing Debit</Table.HeadCell>
                        <Table.HeadCell className="text-end pe-3">Closing Credit</Table.HeadCell>
                    </Table.Head>
                    <tbody>
                        {report.rows.map((row) => (
                            <Table.Row key={row.account_id}>
                                <Table.Cell className="ps-3" label="Code">{row.code}</Table.Cell>
                                <Table.Cell label="Account">{row.name}</Table.Cell>
                                <Table.Cell label="Type" style={{ textTransform: 'capitalize' }}>{row.type}</Table.Cell>
                                <Table.Cell className="text-end" label="Opening debit">{row.opening_debit > 0 && <MoneyDisplay amount={row.opening_debit} />}</Table.Cell>
                                <Table.Cell className="text-end" label="Opening credit">{row.opening_credit > 0 && <MoneyDisplay amount={row.opening_credit} />}</Table.Cell>
                                <Table.Cell className="text-end" label="Debit">
                                    {row.debit > 0 && (
                                        <AmountLink accountId={row.account_id} from={filters.from} to={filters.to} amount={row.debit} />
                                    )}
                                </Table.Cell>
                                <Table.Cell className="text-end" label="Credit">
                                    {row.credit > 0 && (
                                        <AmountLink accountId={row.account_id} from={filters.from} to={filters.to} amount={row.credit} />
                                    )}
                                </Table.Cell>
                                <Table.Cell className="text-end" label="Closing debit">{row.closing_debit > 0 && <MoneyDisplay amount={row.closing_debit} />}</Table.Cell>
                                <Table.Cell className="text-end pe-3" label="Closing credit">
                                    {row.closing_credit > 0 && <MoneyDisplay amount={row.closing_credit} />}
                                </Table.Cell>
                            </Table.Row>
                        ))}
                        <Table.Row style={{ fontWeight: 600 }}>
                            <Table.Cell className="ps-3" colSpan={3} label="">
                                Total
                            </Table.Cell>
                            <Table.Cell className="text-end" label="Opening debit">
                                <MoneyDisplay amount={report.total_opening_debit} />
                            </Table.Cell>
                            <Table.Cell className="text-end" label="Opening credit">
                                <MoneyDisplay amount={report.total_opening_credit} />
                            </Table.Cell>
                            <Table.Cell className="text-end" label="Debit">
                                <MoneyDisplay amount={report.total_debit} />
                            </Table.Cell>
                            <Table.Cell className="text-end" label="Credit">
                                <MoneyDisplay amount={report.total_credit} />
                            </Table.Cell>
                            <Table.Cell className="text-end" label="Closing debit">
                                <MoneyDisplay amount={report.total_closing_debit} />
                            </Table.Cell>
                            <Table.Cell className="text-end pe-3" label="Closing credit">
                                <MoneyDisplay amount={report.total_closing_credit} />
                            </Table.Cell>
                        </Table.Row>
                    </tbody>
                </Table>
            </Card>
        </>
    );
}
