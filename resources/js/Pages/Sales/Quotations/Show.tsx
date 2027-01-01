import { showsTax } from '@/utils/tax';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import { AccountPicker } from '@/Components/finance/AccountPicker';
import { MoneyDisplay } from '@/Components/finance/MoneyDisplay';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { useConfirm } from '@/Components/ui/ConfirmProvider';
import { ExportButton } from '@/Components/ui/ExportButton';
import { InfoTip } from '@/Components/ui/InfoTip';
import { Input } from '@/Components/ui/Input';
import { Table } from '@/Components/ui/Table';
import type { GlDefaults, InvoiceLine, Quotation } from '@/types/finance';
import { formatDate, quotationStatusLabel, quotationStatusVariant } from '@/utils/finance';

interface Props {
    quotation: Quotation;
    baseCurrency: string;
    glDefaults: GlDefaults;
}

function lineTotal(line: InvoiceLine): number {
    return parseFloat(line.quantity) * parseFloat(line.unit_price) * (1 + parseFloat(line.tax_rate) / 100);
}

export default function QuotationsShow({ quotation, baseCurrency, glDefaults }: Props) {
    const confirm = useConfirm();
    const { auth } = usePage<{ auth: { permissions: string[] } }>().props;
    const canCreate = auth.permissions.includes('invoices.create');
    const canManage = auth.permissions.includes('invoices.manage');
    const convertible = quotation.status === 'sent' || quotation.status === 'accepted';
    const [showConvert, setShowConvert] = useState(false);
    const total = quotation.lines.reduce((sum, line) => sum + lineTotal(line), 0);
    const hasTax = quotation.lines.some((line) => parseFloat(line.tax_rate) > 0);
    const isForeign = quotation.currency !== baseCurrency;
    const today = new Date().toISOString().slice(0, 10);

    const form = useForm({
        invoice_number: '',
        issue_date: today,
        due_date: today,
        exchange_rate: '',
        receivable_account_id: glDefaults.receivable,
        tax_payable_account_id: glDefaults.tax_payable,
    });

    async function move(action: 'send' | 'accept' | 'decline', message: string) {
        if (await confirm(message, { variant: action === 'decline' ? 'danger' : 'primary', confirmLabel: 'Yes' })) {
            router.post(route(`quotations.${action}`, quotation.id));
        }
    }

    function convert(e: FormEvent) {
        e.preventDefault();
        form.post(route('quotations.convert', quotation.id));
    }

    return (
        <>
            <Head title={quotation.quotation_number} />

            <PageHeader
                title={quotation.quotation_number}
                subtitle={quotation.client?.name}
                action={
                    <div className="d-flex align-items-center gap-2 flex-wrap">
                        <Badge variant={quotationStatusVariant(quotation.status)}>{quotationStatusLabel(quotation.status)}</Badge>
                        <ExportButton label="Download PDF" href={route('quotations.pdf', quotation.id)} target="_blank" />
                        {quotation.status === 'draft' && canCreate && (
                            <Link href={route('quotations.edit', quotation.id)}>
                                <Button variant="outline">Edit</Button>
                            </Link>
                        )}
                        {quotation.status === 'draft' && canManage && (
                            <Button onClick={() => move('send', 'Mark this quotation as sent? It can no longer be edited. Nothing is emailed.')}>Mark as sent</Button>
                        )}
                        {quotation.status === 'sent' && canManage && (
                            <>
                                <Button variant="outline" onClick={() => move('decline', 'Mark this quotation as declined?')}>
                                    Declined
                                </Button>
                                <Button variant="outline" onClick={() => move('accept', 'Mark this quotation as accepted?')}>
                                    Accepted
                                </Button>
                            </>
                        )}
                        {convertible && canCreate && <Button onClick={() => setShowConvert(true)}>Convert to invoice</Button>}
                    </div>
                }
            />

            {showConvert && convertible && (
                <Card className="mb-3">
                    <form onSubmit={convert} className="row g-3">
                        <div className="col-md-3">
                            <Input
                                label="Invoice number"
                                help="A unique number for the new invoice."
                                value={form.data.invoice_number}
                                onChange={(e) => form.setData('invoice_number', e.target.value)}
                                error={form.errors.invoice_number}
                            />
                        </div>
                        <div className="col-md-3">
                            <Input
                                type="date"
                                label="Issue date"
                                help="The date shown on the invoice. The sale is recorded on this date once the invoice is sent."
                                value={form.data.issue_date}
                                onChange={(e) => form.setData('issue_date', e.target.value)}
                                error={form.errors.issue_date}
                            />
                        </div>
                        <div className="col-md-3">
                            <Input
                                type="date"
                                label="Due date"
                                help="The date payment is expected by."
                                value={form.data.due_date}
                                onChange={(e) => form.setData('due_date', e.target.value)}
                                error={form.errors.due_date}
                            />
                        </div>
                        {isForeign && (
                            <div className="col-md-3">
                                <Input
                                    type="number"
                                    step="0.000001"
                                    min="0"
                                    label={`Exchange rate (1 ${quotation.currency} = ? ${baseCurrency})`}
                                    help="Posts to the ledger in your base currency using this rate."
                                    value={form.data.exchange_rate}
                                    onChange={(e) => form.setData('exchange_rate', e.target.value)}
                                    error={form.errors.exchange_rate}
                                />
                            </div>
                        )}
                        <div className="col-md-4">
                            <span className="fg-label">
                                Receivable account <InfoTip>The account that tracks what the customer owes until they pay.</InfoTip>
                            </span>
                            <AccountPicker
                                value={form.data.receivable_account_id}
                                onChange={(id) => form.setData('receivable_account_id', id)}
                                error={form.errors.receivable_account_id}
                                placeholder="e.g. Accounts Receivable"
                                filterType="asset"
                            />
                        </div>
                        {hasTax && (
                            <div className="col-md-4">
                                <span className="fg-label">
                                    Tax payable account <InfoTip>The account that holds the tax you collect until you pay it to the authority.</InfoTip>
                                </span>
                                <AccountPicker
                                    value={form.data.tax_payable_account_id}
                                    onChange={(id) => form.setData('tax_payable_account_id', id)}
                                    error={form.errors.tax_payable_account_id}
                                    placeholder="e.g. VAT Payable"
                                    filterType="liability"
                                />
                            </div>
                        )}
                        <div className="col-12 d-flex gap-2">
                            <Button type="submit" loading={form.processing}>
                                Create draft invoice
                            </Button>
                            <Button type="button" variant="ghost" onClick={() => setShowConvert(false)}>
                                Cancel
                            </Button>
                        </div>
                    </form>
                </Card>
            )}

            <Card padded={false}>
                <div className="row g-3 p-3" style={{ borderBottom: '1px solid var(--af-border)' }}>
                    <div className="col-md-3">
                        <div style={{ fontSize: '12px', color: 'var(--af-label)' }}>Issue date</div>
                        <div>{formatDate(quotation.issue_date)}</div>
                    </div>
                    <div className="col-md-3">
                        <div style={{ fontSize: '12px', color: 'var(--af-label)' }}>Valid until</div>
                        <div>{formatDate(quotation.valid_until)}</div>
                    </div>
                    {quotation.converted_invoice && (
                        <div className="col-md-3">
                            <div style={{ fontSize: '12px', color: 'var(--af-label)' }}>Invoice</div>
                            <div>
                                <Link href={route('invoices.show', quotation.converted_invoice.id)}>{quotation.converted_invoice.invoice_number}</Link>
                            </div>
                        </div>
                    )}
                    {quotation.notes && (
                        <div className="col-12">
                            <div style={{ fontSize: '12px', color: 'var(--af-label)' }}>Notes</div>
                            <div dir="auto">{quotation.notes}</div>
                        </div>
                    )}
                </div>

                <Table cards>
                    <Table.Head>
                        <Table.HeadCell className="ps-3">Description</Table.HeadCell>
                        <Table.HeadCell className="text-end">Qty</Table.HeadCell>
                        <Table.HeadCell className="text-end">Unit price</Table.HeadCell>
                        {showsTax(quotation.lines) && <Table.HeadCell className="text-end">Tax %</Table.HeadCell>}
                        <Table.HeadCell className="text-end pe-3">Total</Table.HeadCell>
                    </Table.Head>
                    <tbody>
                        {quotation.lines.map((line) => (
                            <Table.Row key={line.id}>
                                <Table.Cell className="ps-3" label="Description">{line.description}</Table.Cell>
                                <Table.Cell className="text-end" label="Qty">{line.quantity}</Table.Cell>
                                <Table.Cell className="text-end" label="Unit price">
                                    <MoneyDisplay amount={line.unit_price} currency={quotation.currency} />
                                </Table.Cell>
                                {showsTax(quotation.lines) && <Table.Cell className="text-end" label="Tax %">{line.tax_rate}%</Table.Cell>}
                                <Table.Cell className="text-end pe-3" label="Total">
                                    <MoneyDisplay amount={lineTotal(line)} currency={quotation.currency} />
                                </Table.Cell>
                            </Table.Row>
                        ))}
                        <Table.Row style={{ fontWeight: 600 }}>
                            <Table.Cell className="ps-3" colSpan={4}>
                                Total
                            </Table.Cell>
                            <Table.Cell className="text-end pe-3" label="Total">
                                <MoneyDisplay amount={total} currency={quotation.currency} />
                            </Table.Cell>
                        </Table.Row>
                    </tbody>
                </Table>
            </Card>
        </>
    );
}
