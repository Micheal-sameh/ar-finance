import { showsTax } from '@/utils/tax';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';
import { emptyInvoiceLine, InvoiceLineEditor, lineSubtotal, lineTotal, type InvoiceLineInput } from '@/Components/finance/InvoiceLineEditor';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Button } from '@/Components/ui/Button';
import { Input } from '@/Components/ui/Input';
import { Select } from '@/Components/ui/Select';
import type { Client, GlDefaults, Quotation } from '@/types/finance';
import { formatMoney } from '@/utils/finance';

interface Props {
    quotation: Quotation | null;
    clients: Client[];
    baseCurrency: string;
    currencyOptions: { code: string; name: string }[];
    glDefaults: GlDefaults;
}

export default function QuotationsForm({ quotation, clients, baseCurrency, currencyOptions, glDefaults }: Props) {
    const today = new Date().toISOString().slice(0, 10);
    const form = useForm({
        client_id: (quotation?.client_id ?? '') as number | '',
        quotation_number: quotation?.quotation_number ?? '',
        issue_date: quotation?.issue_date.slice(0, 10) ?? today,
        valid_until: quotation?.valid_until?.slice(0, 10) ?? '',
        currency: quotation?.currency ?? baseCurrency,
        notes: quotation?.notes ?? '',
        lines: (quotation?.lines.map((line) => ({
            description: line.description,
            quantity: line.quantity,
            unit_price: line.unit_price,
            tax_rate: line.tax_rate,
            account_id: line.account_id,
        })) ?? [emptyInvoiceLine(glDefaults.revenue)]) as InvoiceLineInput[],
    });

    const subtotal = form.data.lines.reduce((sum, line) => sum + lineSubtotal(line), 0);
    const total = form.data.lines.reduce((sum, line) => sum + lineTotal(line), 0);
    const back = quotation ? route('quotations.show', quotation.id) : route('quotations.index');

    function submit(e: FormEvent) {
        e.preventDefault();

        if (quotation) {
            form.put(route('quotations.update', quotation.id));
        } else {
            form.post(route('quotations.store'));
        }
    }

    return (
        <>
            <Head title={quotation ? `Edit ${quotation.quotation_number}` : 'New Quotation'} />

            <PageHeader
                title={quotation ? `Edit ${quotation.quotation_number}` : 'New quotation'}
                subtitle="Nothing posts to the ledger."
                action={
                    <Link href={back} className="button ghost">
                        Cancel
                    </Link>
                }
            />

            <form onSubmit={submit}>
                <div className="form-layout">
                    <div className="form-main">
                        <article className="card form-card">
                            <h2>Quotation details</h2>
                            <div className="form-grid">
                                <div className="wide">
                                    <Select
                                        label="Customer"
                                        help="Who the offer is for. Their details appear on the quotation."
                                        value={form.data.client_id}
                                        onChange={(e) => form.setData('client_id', e.target.value ? Number(e.target.value) : '')}
                                        error={form.errors.client_id}
                                    >
                                        <option value="">Select client…</option>
                                        {clients.map((option) => (
                                            <option key={option.id} value={option.id}>
                                                {option.name}
                                            </option>
                                        ))}
                                    </Select>
                                </div>
                                <Input
                                    label="Quotation number"
                                    help="A unique number for this quotation."
                                    value={form.data.quotation_number}
                                    onChange={(e) => form.setData('quotation_number', e.target.value)}
                                    error={form.errors.quotation_number}
                                    placeholder="QUO-0001"
                                />
                                <Select
                                    label="Currency"
                                    help="The currency you are quoting in. The invoice made from this quotation uses the same one."
                                    value={form.data.currency}
                                    onChange={(e) => form.setData('currency', e.target.value)}
                                    error={form.errors.currency}
                                >
                                    {currencyOptions.map((currency) => (
                                        <option key={currency.code} value={currency.code}>
                                            {currency.code} — {currency.name}
                                        </option>
                                    ))}
                                </Select>
                                <Input
                                    type="date"
                                    label="Issue date"
                                    help="The date shown on the quotation."
                                    value={form.data.issue_date}
                                    onChange={(e) => form.setData('issue_date', e.target.value)}
                                    error={form.errors.issue_date}
                                />
                                <Input
                                    type="date"
                                    label="Valid until"
                                    help="Optional. Printed on the quotation; it does not stop you converting it later."
                                    value={form.data.valid_until}
                                    onChange={(e) => form.setData('valid_until', e.target.value)}
                                    error={form.errors.valid_until}
                                />
                                <div className="wide">
                                    <Input
                                        label="Notes"
                                        help="Optional terms or remarks, printed on the quotation."
                                        value={form.data.notes}
                                        onChange={(e) => form.setData('notes', e.target.value)}
                                        error={form.errors.notes}
                                    />
                                </div>
                            </div>
                        </article>

                        <article className="card line-card">
                            <div className="card-head">
                                <div>
                                    <h2>Line items</h2>
                                    <p>Add products or services to this quotation</p>
                                </div>
                            </div>
                            <InvoiceLineEditor
                                lines={form.data.lines}
                                onChange={(lines) => form.setData('lines', lines)}
                                currency={form.data.currency}
                                errors={form.errors as Record<string, string>}
                                defaultAccountId={glDefaults.revenue}
                            />
                        </article>
                    </div>

                    <aside className="summary-card card">
                        <h2>Quotation summary</h2>
                        <div className="summary-lines">
                            <div>
                                <span>Subtotal</span>
                                <span className="money">{formatMoney(subtotal, form.data.currency)}</span>
                            </div>
                            {showsTax(form.data.lines) && (
                                <div>
                                    <span>Tax</span>
                                    <span className="money">{formatMoney(total - subtotal, form.data.currency)}</span>
                                </div>
                            )}
                            <div className="total">
                                <span>Total</span>
                                <span className="money">{formatMoney(total, form.data.currency)}</span>
                            </div>
                        </div>
                        <Button type="submit" loading={form.processing}>
                            {quotation ? 'Save changes' : 'Save draft'}
                        </Button>
                    </aside>
                </div>
            </form>
        </>
    );
}
