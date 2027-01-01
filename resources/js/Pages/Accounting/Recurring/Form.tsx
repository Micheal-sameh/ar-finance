import { Head, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';
import { emptyJournalLine, JournalLineEditor, toBase, type JournalLineInput } from '@/Components/finance/JournalLineEditor';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Button } from '@/Components/ui/Button';
import { Input } from '@/Components/ui/Input';
import { Select } from '@/Components/ui/Select';
import { useAccounts } from '@/hooks/useAccounts';

interface RecurringForm {
    description: string;
    reference: string;
    frequency: string;
    next_due_date: string;
    end_date: string;
    lines: JournalLineInput[];
}

interface Props {
    template: (Omit<RecurringForm, 'reference' | 'end_date'> & { id: number; reference: string | null; end_date: string | null }) | null;
    baseCurrency: string;
}

function formatMoney(value: number, currency: string): string {
    return `${currency} ${value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

export default function RecurringFormPage({ template, baseCurrency }: Props) {
    const form = useForm<RecurringForm>({
        description: template?.description ?? '',
        reference: template?.reference ?? '',
        frequency: template?.frequency ?? 'monthly',
        next_due_date: template?.next_due_date ?? new Date().toISOString().slice(0, 10),
        end_date: template?.end_date ?? '',
        lines: template?.lines ?? [emptyJournalLine(), emptyJournalLine()],
    });

    const { accounts } = useAccounts();
    // No Central Bank pre-fill here: the rate is reused on every posting, so the user must choose it.
    const conversions = form.data.lines.map((line) => {
        const currency = accounts.find((account) => account.id === line.account_id)?.currency;

        return currency && currency !== baseCurrency ? { currency, rate: line.exchange_rate ?? '' } : null;
    });

    const total = (side: 'debit' | 'credit') =>
        form.data.lines.reduce((sum, line, index) => {
            const amount = parseFloat(line[side]) || 0;
            const conversion = conversions[index];

            return sum + (conversion ? toBase(amount, conversion.rate) : amount);
        }, 0);
    const totalDebit = total('debit');
    const totalCredit = total('credit');
    const isBalanced = Math.abs(totalDebit - totalCredit) < 0.005 && totalDebit > 0;

    function submit(e: FormEvent) {
        e.preventDefault();
        form.transform((data) => ({
            ...data,
            lines: data.lines.map((line, index) => ({
                ...line,
                exchange_rate: conversions[index]?.rate || null,
                debit: line.debit || '0',
                credit: line.credit || '0',
            })),
        }));

        if (template) {
            form.put(route('recurring-journals.update', template.id));
        } else {
            form.post(route('recurring-journals.store'));
        }
    }

    const title = template ? 'Edit recurring entry' : 'New recurring entry';
    const errors = Object.entries(form.errors as Record<string, string>).map(([key, message]) => {
        const line = key.match(/^lines\.(\d+)\./);

        return line ? `Line ${Number(line[1]) + 1}: ${message}` : message;
    });

    return (
        <>
            <Head title={title} />

            <PageHeader title={title} subtitle="The entry is posted to the general ledger automatically on each due date." />

            {errors.length > 0 && (
                <div role="alert" className="mb-3" style={{ color: 'var(--af-danger)', fontSize: '13px', border: '1px solid var(--af-danger)', borderRadius: 'var(--af-radius-sm)', padding: '10px 14px' }}>
                    <strong>This entry could not be saved:</strong>
                    <ul className="mb-0 mt-1 ps-3">
                        {errors.map((message, index) => (
                            <li key={index}>{message}</li>
                        ))}
                    </ul>
                </div>
            )}

            <form onSubmit={submit}>
                <article className="card form-card">
                    <div className="form-grid">
                        <div className="wide">
                            <Input
                                label="Description"
                                help="A short explanation, used as the description of every entry this posts."
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                                error={form.errors.description}
                                placeholder="e.g. Office rent"
                            />
                        </div>
                        <Input
                            label="Reference"
                            help="An optional note copied onto every posted entry, such as a contract number."
                            value={form.data.reference}
                            onChange={(e) => form.setData('reference', e.target.value)}
                            error={form.errors.reference}
                            placeholder="Optional"
                        />
                        <Select
                            label="Repeats"
                            help="How often the entry is posted. Monthly and yearly keep the day of the first date; in a shorter month the last day is used."
                            value={form.data.frequency}
                            onChange={(e) => form.setData('frequency', e.target.value)}
                            error={form.errors.frequency}
                        >
                            <option value="weekly">Weekly</option>
                            <option value="monthly">Monthly</option>
                            <option value="yearly">Yearly</option>
                        </Select>
                        <Input
                            type="date"
                            label="Next due date"
                            help="The date of the next entry. If it is today or earlier, it is posted within an hour, together with every date missed since."
                            value={form.data.next_due_date}
                            onChange={(e) => form.setData('next_due_date', e.target.value)}
                            error={form.errors.next_due_date}
                        />
                        <Input
                            type="date"
                            label="End date"
                            help="Optional. Nothing is posted with a date after this one."
                            value={form.data.end_date}
                            onChange={(e) => form.setData('end_date', e.target.value)}
                            error={form.errors.end_date}
                        />
                    </div>
                </article>

                <article className="card journal-lines">
                    <div className="card-head">
                        <div>
                            <h2>Entry lines</h2>
                            <p>Debits and credits must be equal</p>
                        </div>
                    </div>
                    <JournalLineEditor
                        lines={form.data.lines}
                        onChange={(lines) => form.setData('lines', lines)}
                        conversions={conversions}
                        baseCurrency={baseCurrency}
                        errors={form.errors as Record<string, string>}
                    />
                    <div className="journal-total">
                        <span>Totals</span>
                        <b>{formatMoney(totalDebit, baseCurrency)}</b>
                        <b>{formatMoney(totalCredit, baseCurrency)}</b>
                        <span />
                    </div>
                </article>

                <div className="d-flex justify-content-end mt-3">
                    <Button type="submit" disabled={!isBalanced || form.processing}>
                        {form.processing ? 'Saving...' : 'Save recurring entry'}
                    </Button>
                </div>
            </form>
        </>
    );
}
