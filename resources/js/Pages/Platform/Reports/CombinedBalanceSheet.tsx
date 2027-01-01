import { Head, Link, router } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import { MoneyDisplay } from '@/Components/finance/MoneyDisplay';
import { ProfitLossSection } from '@/Components/finance/ProfitLossSection';
import { ReportTitle } from '@/Components/finance/ReportTitle';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Input } from '@/Components/ui/Input';

interface Row {
    code: string;
    name: string;
    balance: number;
}

interface Sheet {
    base_currency: string;
    assets: Row[];
    liabilities: Row[];
    equity: Row[];
    total_assets: number;
    total_liabilities: number;
    total_equity: number;
    is_balanced: boolean;
}

interface Props {
    sheets: Sheet[];
    filters: { as_of: string };
}

export default function PlatformCombinedBalanceSheet({ sheets, filters }: Props) {
    const [asOf, setAsOf] = useState(filters.as_of);

    function applyFilter(e: FormEvent) {
        e.preventDefault();
        router.get(route('platform.reports.balance-sheet.combined'), { as_of: asOf }, { preserveState: true });
    }

    return (
        <>
            <Head title="Balance Sheet — All Services Combined" />

            <PageHeader
                title="Balance Sheet — All Services Combined"
                subtitle="All services added together, account by account. Transfers between services are not removed."
                action={
                    <Link href={route('platform.reports.balance-sheet', { as_of: filters.as_of })}>
                        <Button variant="outline">Compare services</Button>
                    </Link>
                }
            />

            <Card style={{ padding: '28px 42px', maxWidth: '930px', margin: '0 auto' }}>
                <form onSubmit={applyFilter} className="af-filter-bar mb-4">
                    <div style={{ maxWidth: '180px' }}>
                        <Input type="date" label="As of" help="Shows balances as they stood at the end of this day, counting everything posted up to and including it." value={asOf} onChange={(e) => setAsOf(e.target.value)} />
                    </div>
                    <Button type="submit" variant="outline">
                        Apply
                    </Button>
                </form>

                {sheets.map((sheet) => (
                    <div key={sheet.base_currency} className="mb-4">
                        <ReportTitle title="Balance Sheet" period={`As of ${filters.as_of} · ${sheet.base_currency}`} />

                        <div className="d-flex justify-content-end">
                            <Badge variant={sheet.is_balanced ? 'success' : 'danger'}>{sheet.is_balanced ? 'Balanced' : 'Out of balance'}</Badge>
                        </div>

                        {(
                            [
                                ['Assets', sheet.assets, sheet.total_assets, 'No asset balances as of this date.'],
                                ['Liabilities', sheet.liabilities, sheet.total_liabilities, 'No liability balances as of this date.'],
                                ['Equity', sheet.equity, sheet.total_equity, 'No equity balances as of this date.'],
                            ] as const
                        ).map(([title, rows, total, empty]) => (
                            <ProfitLossSection
                                key={title}
                                title={title}
                                rows={rows.map((row) => ({ key: `${row.code}|${row.name}`, label: row.name, amount: row.balance }))}
                                totalLabel={`Total ${title}`}
                                total={total}
                                currency={sheet.base_currency}
                                emptyLabel={empty}
                            />
                        ))}

                        <div className="d-flex align-items-center justify-content-between pt-3" style={{ borderTop: '2px solid var(--af-navy)', fontSize: '16px', fontWeight: 700 }}>
                            <span>Liabilities + Equity</span>
                            <MoneyDisplay amount={sheet.total_liabilities + sheet.total_equity} currency={sheet.base_currency} />
                        </div>
                    </div>
                ))}
            </Card>
        </>
    );
}
