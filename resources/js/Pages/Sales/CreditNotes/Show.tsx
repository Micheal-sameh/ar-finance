import { showsTax } from '@/utils/tax';
import { Head, Link } from '@inertiajs/react';
import { MoneyDisplay } from '@/Components/finance/MoneyDisplay';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Card } from '@/Components/ui/Card';
import { ExportButton } from '@/Components/ui/ExportButton';
import { Table } from '@/Components/ui/Table';
import type { CreditNote } from '@/types/finance';
import { formatDate } from '@/utils/finance';

export default function CreditNotesShow({ creditNote }: { creditNote: CreditNote }) {
    return (
        <>
            <Head title={creditNote.credit_note_number} />

            <PageHeader
                title={creditNote.credit_note_number}
                subtitle={creditNote.client?.name}
                action={<ExportButton label="Download PDF" href={route('credit-notes.pdf', creditNote.id)} target="_blank" />}
            />

            <Card padded={false}>
                <div className="row g-3 p-3" style={{ borderBottom: '1px solid var(--af-border)' }}>
                    <div className="col-md-3">
                        <div style={{ fontSize: '12px', color: 'var(--af-label)' }}>Date</div>
                        <div>{formatDate(creditNote.issue_date)}</div>
                    </div>
                    <div className="col-md-3">
                        <div style={{ fontSize: '12px', color: 'var(--af-label)' }}>Against invoice</div>
                        <div>
                            <Link href={route('invoices.show', creditNote.invoice_id)}>{creditNote.invoice?.invoice_number}</Link>
                        </div>
                    </div>
                    <div className="col-md-6">
                        <div style={{ fontSize: '12px', color: 'var(--af-label)' }}>Reason</div>
                        <div dir="auto">{creditNote.reason ?? '—'}</div>
                    </div>
                </div>

                <Table cards>
                    <Table.Head>
                        <Table.HeadCell className="ps-3">Description</Table.HeadCell>
                        <Table.HeadCell className="text-end">Amount</Table.HeadCell>
                        {showsTax((creditNote.lines ?? [])) && <Table.HeadCell className="text-end">Tax %</Table.HeadCell>}
                        <Table.HeadCell>Account</Table.HeadCell>
                        <Table.HeadCell className="text-end pe-3">Total</Table.HeadCell>
                    </Table.Head>
                    <tbody>
                        {(creditNote.lines ?? []).map((line) => (
                            <Table.Row key={line.id}>
                                <Table.Cell className="ps-3" label="Description">{line.description}</Table.Cell>
                                <Table.Cell className="text-end" label="Amount">
                                    <MoneyDisplay amount={line.amount} currency={creditNote.currency} />
                                </Table.Cell>
                                {showsTax((creditNote.lines ?? [])) && <Table.Cell className="text-end" label="Tax %">{line.tax_rate}%</Table.Cell>}
                                <Table.Cell label="Account">{line.account ? `${line.account.code} · ${line.account.name}` : '—'}</Table.Cell>
                                <Table.Cell className="text-end pe-3" label="Total">
                                    <MoneyDisplay amount={Number(line.amount) + Number(line.tax_amount)} currency={creditNote.currency} />
                                </Table.Cell>
                            </Table.Row>
                        ))}
                        <Table.Row style={{ fontWeight: 600 }}>
                            <Table.Cell className="ps-3" colSpan={showsTax((creditNote.lines ?? [])) ? 4 : 3}>
                                Total credit
                            </Table.Cell>
                            <Table.Cell className="text-end pe-3" label="Total credit">
                                <MoneyDisplay amount={creditNote.total} currency={creditNote.currency} />
                            </Table.Cell>
                        </Table.Row>
                    </tbody>
                </Table>
            </Card>
        </>
    );
}
