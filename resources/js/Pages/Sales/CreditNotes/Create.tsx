import { showsTax } from '@/utils/tax';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';
import { AccountPicker } from '@/Components/finance/AccountPicker';
import { MoneyDisplay } from '@/Components/finance/MoneyDisplay';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { InfoTip } from '@/Components/ui/InfoTip';
import { Input } from '@/Components/ui/Input';
import { Table } from '@/Components/ui/Table';
import type { Invoice } from '@/types/finance';

interface CreditableLine {
    invoice_line_id: number;
    description: string;
    tax_rate: number;
    subtotal: number;
    remaining: number;
    remaining_tax: number;
}

interface Props {
    invoice: Invoice;
    lines: CreditableLine[];
    blockedReason: string | null;
    needsFxAccount: boolean;
    suggestedNumber: string;
}

const round = (value: number) => Math.round((value + Number.EPSILON) * 100) / 100;

export default function CreditNotesCreate({ invoice, lines, blockedReason, needsFxAccount, suggestedNumber }: Props) {
    const form = useForm({
        credit_note_number: suggestedNumber,
        issue_date: new Date().toISOString().slice(0, 10),
        reason: '',
        fx_gain_loss_account_id: null as number | null,
        amounts: {} as Record<number, string>,
    });
    const errors = form.errors as Record<string, string>;
    const chosen = lines.filter((line) => parseFloat(form.data.amounts[line.invoice_line_id] ?? '') > 0);
    const total = chosen.reduce((sum, line) => {
        const amount = round(parseFloat(form.data.amounts[line.invoice_line_id]));
        const tax = amount >= line.remaining ? line.remaining_tax : Math.min(round((amount * line.tax_rate) / 100), line.remaining_tax);

        return sum + amount + tax;
    }, 0);

    function creditEverything() {
        form.setData('amounts', Object.fromEntries(lines.map((line) => [line.invoice_line_id, line.remaining > 0 ? line.remaining.toFixed(2) : ''])));
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        form.transform(({ amounts, ...data }) => ({
            ...data,
            lines: chosen.map((line) => ({ invoice_line_id: line.invoice_line_id, amount: amounts[line.invoice_line_id] })),
        }));
        form.post(route('invoices.credit-notes.store', invoice.id));
    }

    return (
        <>
            <Head title={`Credit ${invoice.invoice_number}`} />

            <PageHeader
                title={`Credit note for ${invoice.invoice_number}`}
                subtitle="Posts to the ledger as soon as you issue it and can't be edited afterwards."
                action={
                    <Link href={route('invoices.show', invoice.id)} className="button ghost">
                        Back to invoice
                    </Link>
                }
            />

            {blockedReason ? (
                <Card>{blockedReason}</Card>
            ) : (
                <form onSubmit={submit}>
                    <Card className="mb-3">
                        <div className="row g-3">
                            <div className="col-md-3">
                                <Input
                                    label="Credit note number"
                                    help="A unique number for this credit note, shown on the document you give the customer."
                                    value={form.data.credit_note_number}
                                    onChange={(e) => form.setData('credit_note_number', e.target.value)}
                                    error={errors.credit_note_number}
                                />
                            </div>
                            <div className="col-md-3">
                                <Input
                                    type="date"
                                    label="Date"
                                    help="The credit is recorded in the ledger on this date. It can't be earlier than the invoice date."
                                    value={form.data.issue_date}
                                    onChange={(e) => form.setData('issue_date', e.target.value)}
                                    error={errors.issue_date}
                                />
                            </div>
                            <div className="col-md-6">
                                <Input
                                    label="Reason"
                                    help="Optional. Printed on the credit note, for example “returned goods”."
                                    value={form.data.reason}
                                    onChange={(e) => form.setData('reason', e.target.value)}
                                    error={errors.reason}
                                />
                            </div>
                            {needsFxAccount && (
                                <div className="col-md-6">
                                    <span className="fg-label">
                                        FX gain/loss account{' '}
                                        <InfoTip>
                                            This invoice was revalued after it was sent. The difference between the rate on the invoice and the revalued rate is
                                            recorded here.
                                        </InfoTip>
                                    </span>
                                    <AccountPicker
                                        value={form.data.fx_gain_loss_account_id}
                                        onChange={(id) => form.setData('fx_gain_loss_account_id', id)}
                                        error={errors.fx_gain_loss_account_id}
                                        placeholder="e.g. FX Gain/Loss"
                                    />
                                </div>
                            )}
                        </div>
                    </Card>

                    <Card padded={false} className="mb-3">
                        <Table cards>
                            <Table.Head>
                                <Table.HeadCell className="ps-3">Invoice line</Table.HeadCell>
                                <Table.HeadCell className="text-end">{showsTax(lines) ? 'Invoiced (before tax)' : 'Invoiced'}</Table.HeadCell>
                                <Table.HeadCell className="text-end">Left to credit</Table.HeadCell>
                                {showsTax(lines) && <Table.HeadCell className="text-end">Tax %</Table.HeadCell>}
                                <Table.HeadCell className="pe-3">
                                    {showsTax(lines) ? 'Credit (before tax)' : 'Credit'}{' '}
                                    <InfoTip>
                                        How much of this line to take back. Leave empty to keep the line as it is.
                                    </InfoTip>
                                </Table.HeadCell>
                            </Table.Head>
                            <tbody>
                                {lines.map((line) => (
                                    <Table.Row key={line.invoice_line_id}>
                                        <Table.Cell className="ps-3" label="Invoice line">{line.description}</Table.Cell>
                                        <Table.Cell className="text-end" label="Invoiced">
                                            <MoneyDisplay amount={line.subtotal} currency={invoice.currency} />
                                        </Table.Cell>
                                        <Table.Cell className="text-end" label="Left to credit">
                                            <MoneyDisplay amount={line.remaining} currency={invoice.currency} />
                                        </Table.Cell>
                                        {showsTax(lines) && <Table.Cell className="text-end" label="Tax %">{line.tax_rate}%</Table.Cell>}
                                        <Table.Cell className="pe-3" label="Credit">
                                            <Input
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                max={line.remaining}
                                                aria-label={`Amount to credit on ${line.description}`}
                                                disabled={line.remaining <= 0}
                                                value={form.data.amounts[line.invoice_line_id] ?? ''}
                                                onChange={(e) => form.setData('amounts', { ...form.data.amounts, [line.invoice_line_id]: e.target.value })}
                                                error={errors[`lines.${chosen.indexOf(line)}.amount`]}
                                            />
                                        </Table.Cell>
                                    </Table.Row>
                                ))}
                            </tbody>
                        </Table>
                    </Card>

                    {errors.lines && <div style={{ color: 'var(--af-danger)', fontSize: '12px' }}>{errors.lines}</div>}

                    <div className="d-flex align-items-center justify-content-between gap-2 flex-wrap">
                        <Button type="button" variant="outline" onClick={creditEverything}>
                            Credit everything left
                        </Button>
                        <div className="d-flex align-items-center gap-3">
                            <b>
                                Total credit: <MoneyDisplay amount={total} currency={invoice.currency} />
                            </b>
                            <Button type="submit" loading={form.processing} disabled={chosen.length === 0}>
                                Issue credit note
                            </Button>
                        </div>
                    </div>
                </form>
            )}
        </>
    );
}
