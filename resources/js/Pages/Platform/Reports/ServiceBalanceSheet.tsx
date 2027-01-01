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
import type { BalanceSheetReport } from '@/types/finance';

interface Props {
    service: { id: number; name: string; base_currency: string };
    report: BalanceSheetReport;
    filters: { as_of: string };
}

export default function PlatformServiceBalanceSheet({ service, report, filters }: Props) {
    const [asOf, setAsOf] = useState(filters.as_of);
    const currency = service.base_currency;

    function applyFilter(e: FormEvent) {
        e.preventDefault();
        router.get(route('platform.reports.balance-sheet.show', service.id), { as_of: asOf }, { preserveState: true });
    }

    const sections = [
        { title: 'Assets', rows: report.assets, total: report.total_assets, empty: 'No asset balances as of this date.' },
        { title: 'Liabilities', rows: report.liabilities, total: report.total_liabilities, empty: 'No liability balances as of this date.' },
        { title: 'Equity', rows: report.equity, total: report.total_equity, empty: 'No equity balances as of this date.' },
    ];

    return (
        <>
            <Head title={`Balance Sheet — ${service.name}`} />

            <PageHeader
                title={service.name}
                subtitle="This service's assets, liabilities and equity, account by account."
                action={
                    <div className="d-flex align-items-center gap-2">
                        <Badge variant={report.is_balanced ? 'success' : 'danger'}>{report.is_balanced ? 'Balanced' : 'Out of balance'}</Badge>
                        <Link href={route('platform.reports.balance-sheet', { as_of: filters.as_of })}>All services</Link>
                    </div>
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

                <ReportTitle title="Balance Sheet" period={`As of ${filters.as_of}`} />

                {sections.map((section) => (
                    <ProfitLossSection
                        key={section.title}
                        title={section.title}
                        rows={section.rows.map((row) => ({ key: row.account_id, label: row.name, amount: row.balance, accountId: row.account_id }))}
                        totalLabel={`Total ${section.title}`}
                        total={section.total}
                        currency={currency}
                        emptyLabel={section.empty}
                        linkTo={report.as_of}
                    />
                ))}

                <div className="d-flex align-items-center justify-content-between pt-3" style={{ borderTop: '2px solid var(--af-navy)', fontSize: '16px', fontWeight: 700 }}>
                    <span>Liabilities + Equity</span>
                    <MoneyDisplay amount={report.total_liabilities + report.total_equity} currency={currency} />
                </div>
            </Card>
        </>
    );
}
