import { showsTax } from '@/utils/tax';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { AccountPicker } from '@/Components/finance/AccountPicker';
import { MoneyDisplay } from '@/Components/finance/MoneyDisplay';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { useConfirm } from '@/Components/ui/ConfirmProvider';
import { ExportButton } from '@/Components/ui/ExportButton';
import { Input } from '@/Components/ui/Input';
import { Table } from '@/Components/ui/Table';
import type { Invoice } from '@/types/finance';
import { formatDate, formatDateTime, invoiceCreditedTotal, invoiceStatusVariant } from '@/utils/finance';
import { InfoTip } from '@/Components/ui/InfoTip';

interface Props {
    invoice: Invoice;
}

function lineTotal(line: Invoice['lines'][number]): number {
    return parseFloat(line.quantity) * parseFloat(line.unit_price) * (1 + parseFloat(line.tax_rate) / 100);
}

export default function InvoicesShow({ invoice }: Props) {
    const confirm = useConfirm();
    const [showPaymentForm, setShowPaymentForm] = useState(false);
    const total = invoice.lines.reduce((sum, line) => sum + lineTotal(line), 0);
    const credited = invoiceCreditedTotal(invoice);
    const { auth } = usePage<{ auth: { permissions: string[] } }>().props;
    const canCredit = (invoice.status === 'sent' || invoice.status === 'overdue') && auth.permissions.includes('invoices.manage');

    const isForeignCurrency = invoice.currency.trim().toUpperCase() !== 'EGP';

    const paymentForm = useForm({
        payment_account_id: null as number | null,
        settlement_exchange_rate: invoice.exchange_rate,
        fx_gain_loss_account_id: null as number | null,
    });

    async function send() {
        if (
            await confirm('Send this invoice? This posts revenue to the ledger and it can no longer be edited.', {
                variant: 'primary',
                confirmLabel: 'Send',
            })
        ) {
            router.post(route('invoices.send', invoice.id));
        }
    }

    function recordPayment() {
        paymentForm.post(route('invoices.record-payment', invoice.id), {
            onSuccess: () => setShowPaymentForm(false),
        });
    }

    async function voidInvoice() {
        if (await confirm('Void this draft invoice?', { variant: 'danger', confirmLabel: 'Void' })) {
            router.post(route('invoices.void', invoice.id));
        }
    }

    return (
        <>
            <Head title={invoice.invoice_number} />

            <PageHeader
                title={invoice.invoice_number}
                subtitle={invoice.client?.name}
                action={
                    <div className="d-flex align-items-center gap-2">
                        <Badge variant={invoiceStatusVariant(invoice.status)}>{invoice.status}</Badge>
                        <ExportButton label="Download PDF" href={route('invoices.pdf', invoice.id)} target="_blank" />
                        {invoice.status === 'draft' && (
                            <>
                                <Button variant="outline" onClick={voidInvoice}>
                                    Void
                                </Button>
                                <Button onClick={send}>Send Invoice</Button>
                            </>
                        )}
                        {canCredit && (
                            <Link href={route('invoices.credit-notes.create', invoice.id)}>
                                <Button variant="outline">Credit note</Button>
                            </Link>
                        )}
                        {invoice.status === 'sent' && (
                            <Button onClick={() => setShowPaymentForm(true)}>Record Payment</Button>
                        )}
                    </div>
                }
            />

            {showPaymentForm && (
                <Card className="mb-3">
                    <div className="d-flex align-items-end gap-2 flex-wrap">
                        <div style={{ maxWidth: '320px', flex: 1 }}>
                            <label className="d-block mb-1" style={{ fontSize: '13px', color: 'var(--af-label)' }}>
                                Deposit into <InfoTip>The bank or cash account that receives the customer payment.</InfoTip>
                            </label>
                            <AccountPicker
                                value={paymentForm.data.payment_account_id}
                                onChange={(id) => paymentForm.setData('payment_account_id', id)}
                                error={paymentForm.errors.payment_account_id}
                                placeholder="e.g. Bank account"
                                filterType="asset"
                            />
                        </div>
                        {isForeignCurrency && (
                            <>
                                <div style={{ maxWidth: '200px' }}>
                                    <Input
                                        type="number"
                                        step="0.000001"
                                        min="0"
                                        label="Settlement rate"
                                        value={paymentForm.data.settlement_exchange_rate}
                                        onChange={(e) => paymentForm.setData('settlement_exchange_rate', e.target.value)}
                                        error={paymentForm.errors.settlement_exchange_rate}
                                        help={`Booked at ${invoice.exchange_rate}`}
                                    />
                                </div>
                                <div style={{ maxWidth: '260px', flex: 1 }}>
                                    <label className="d-block mb-1" style={{ fontSize: '13px', color: 'var(--af-label)' }}>
                                        FX gain/loss account (if rate differs) <InfoTip>If the exchange rate today differs from the rate on the invoice, the difference is recorded here as a gain or loss.</InfoTip>
                                    </label>
                                    <AccountPicker
                                        value={paymentForm.data.fx_gain_loss_account_id}
                                        onChange={(id) => paymentForm.setData('fx_gain_loss_account_id', id)}
                                        error={paymentForm.errors.fx_gain_loss_account_id}
                                        placeholder="e.g. FX Gain/Loss"
                                    />
                                </div>
                            </>
                        )}
                        <Button onClick={recordPayment} loading={paymentForm.processing}>
                            Confirm Payment
                        </Button>
                        <Button variant="ghost" onClick={() => setShowPaymentForm(false)}>
                            Cancel
                        </Button>
                    </div>
                </Card>
            )}

            <Card padded={false}>
                <div className="row g-3 p-3" style={{ borderBottom: '1px solid var(--af-border)' }}>
                    <div className="col-md-3">
                        <div style={{ fontSize: '12px', color: 'var(--af-label)' }}>Issue date</div>
                        <div>{formatDate(invoice.issue_date)}</div>
                    </div>
                    <div className="col-md-3">
                        <div style={{ fontSize: '12px', color: 'var(--af-label)' }}>Due date</div>
                        <div>{formatDate(invoice.due_date)}</div>
                    </div>
                    <div className="col-md-3">
                        <div style={{ fontSize: '12px', color: 'var(--af-label)' }}>Receivable account</div>
                        <div>{invoice.receivable_account ? `${invoice.receivable_account.code} · ${invoice.receivable_account.name}` : '—'}</div>
                    </div>
                    <div className="col-md-3">
                        <div style={{ fontSize: '12px', color: 'var(--af-label)' }}>Paid at</div>
                        <div>{formatDateTime(invoice.paid_at)}</div>
                    </div>
                </div>

                <Table cards>
                    <Table.Head>
                        <Table.HeadCell className="ps-3">Description</Table.HeadCell>
                        <Table.HeadCell className="text-end">Qty</Table.HeadCell>
                        <Table.HeadCell className="text-end">Unit price</Table.HeadCell>
                        {showsTax(invoice.lines) && <Table.HeadCell className="text-end">Tax %</Table.HeadCell>}
                        <Table.HeadCell>Account</Table.HeadCell>
                        <Table.HeadCell className="text-end pe-3">Total</Table.HeadCell>
                    </Table.Head>
                    <tbody>
                        {invoice.lines.map((line) => (
                            <Table.Row key={line.id}>
                                <Table.Cell className="ps-3" label="Description">{line.description}</Table.Cell>
                                <Table.Cell className="text-end" label="Qty">{line.quantity}</Table.Cell>
                                <Table.Cell className="text-end" label="Unit price">
                                    <MoneyDisplay amount={line.unit_price} currency={invoice.currency} />
                                </Table.Cell>
                                {showsTax(invoice.lines) && <Table.Cell className="text-end" label="Tax %">{line.tax_rate}%</Table.Cell>}
                                <Table.Cell label="Account">{line.account ? `${line.account.code} · ${line.account.name}` : '—'}</Table.Cell>
                                <Table.Cell className="text-end pe-3" label="Total">
                                    <MoneyDisplay amount={lineTotal(line)} currency={invoice.currency} />
                                </Table.Cell>
                            </Table.Row>
                        ))}
                        <Table.Row style={{ fontWeight: 600 }}>
                            <Table.Cell className="ps-3" colSpan={5}>
                                Total
                            </Table.Cell>
                            <Table.Cell className="text-end pe-3" label="Total">
                                <MoneyDisplay amount={total} currency={invoice.currency} />
                            </Table.Cell>
                        </Table.Row>
                        {(invoice.credit_notes ?? []).map((note) => (
                            <Table.Row key={`credit-${note.id}`}>
                                <Table.Cell className="ps-3" colSpan={5}>
                                    <Link href={route('credit-notes.show', note.id)}>Credit note {note.credit_note_number}</Link> · {formatDate(note.issue_date)}
                                </Table.Cell>
                                <Table.Cell className="text-end pe-3" label="Credited">
                                    <MoneyDisplay amount={-parseFloat(note.total)} currency={invoice.currency} />
                                </Table.Cell>
                            </Table.Row>
                        ))}
                        {credited > 0 && (
                            <Table.Row style={{ fontWeight: 600 }}>
                                <Table.Cell className="ps-3" colSpan={5}>
                                    Total after credit notes
                                </Table.Cell>
                                <Table.Cell className="text-end pe-3" label="After credit notes">
                                    <MoneyDisplay amount={total - credited} currency={invoice.currency} />
                                </Table.Cell>
                            </Table.Row>
                        )}
                    </tbody>
                </Table>
            </Card>
        </>
    );
}
