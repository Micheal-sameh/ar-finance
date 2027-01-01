import { Head, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { useConfirm } from '@/Components/ui/ConfirmProvider';
import { Input } from '@/Components/ui/Input';
import { Table } from '@/Components/ui/Table';
import type { PeriodLockChange } from '@/types/finance';

interface Props {
    lockDate: string | null;
    history: PeriodLockChange[];
}

export default function PeriodLockIndex({ lockDate, history }: Props) {
    const confirm = useConfirm();
    const form = useForm<{ lock_date: string | null }>({ lock_date: lockDate ?? '' });

    function save(value: string | null) {
        form.transform(() => ({ lock_date: value }));
        form.put(route('period-lock.update'), { preserveScroll: true, onSuccess: () => form.setData('lock_date', value ?? '') });
    }

    async function submit(e: FormEvent) {
        e.preventDefault();
        const value = form.data.lock_date;

        if (!value) {
            return;
        }

        const reopens = lockDate !== null && value < lockDate;
        const message = reopens
            ? `Reopen the books after ${value}? Entries dated from the next day onwards can be posted again.`
            : `Close the books up to ${value}? Nothing dated on or before it can be posted.`;

        if (await confirm(message, { confirmLabel: reopens ? 'Reopen' : 'Close period', variant: 'primary' })) {
            save(value);
        }
    }

    async function reopenAll() {
        if (await confirm('Remove the lock date? Entries of any date can be posted again.', { confirmLabel: 'Remove lock' })) {
            save(null);
        }
    }

    return (
        <>
            <Head title="Close Period" />

            <PageHeader title="Close Period" subtitle="Lock finished months so that nothing new can be posted into them." />

            <Card className="mb-4">
                <p className="mb-3" style={{ fontSize: '14px' }}>
                    {lockDate ? (
                        <>
                            The books are closed up to and including <strong>{lockDate}</strong>.
                        </>
                    ) : (
                        'No period is closed. Entries of any date can be posted.'
                    )}
                </p>
                <form onSubmit={submit} className="d-flex gap-2 align-items-end flex-wrap">
                    <div style={{ flex: '0 1 260px' }}>
                        <Input
                            type="date"
                            name="lock_date"
                            label="Lock date"
                            help="Nothing dated on or before this day can be posted, from any screen or import. Pick an earlier date to reopen the days after it. It cannot be later than today."
                            value={form.data.lock_date ?? ''}
                            onChange={(e) => form.setData('lock_date', e.target.value)}
                            error={form.errors.lock_date}
                            required
                        />
                    </div>
                    <Button type="submit" loading={form.processing}>
                        Save
                    </Button>
                    {lockDate && (
                        <Button type="button" variant="outline" disabled={form.processing} onClick={reopenAll}>
                            Remove lock
                        </Button>
                    )}
                </form>
            </Card>

            <Card>
                <h2 className="mb-3" style={{ fontSize: '16px' }}>
                    Recent changes
                </h2>
                {history.length === 0 ? (
                    <p className="mb-0" style={{ color: 'var(--af-label)', fontSize: '13px' }}>
                        The lock date has never been changed.
                    </p>
                ) : (
                    <Table cards>
                        <Table.Head>
                            <Table.HeadCell>When</Table.HeadCell>
                            <Table.HeadCell>Who</Table.HeadCell>
                            <Table.HeadCell>From</Table.HeadCell>
                            <Table.HeadCell>To</Table.HeadCell>
                        </Table.Head>
                        <tbody>
                            {history.map((change) => (
                                <Table.Row key={change.id}>
                                    <Table.Cell label="When">{new Date(change.changed_at).toLocaleString()}</Table.Cell>
                                    <Table.Cell label="Who">{change.user ?? '—'}</Table.Cell>
                                    <Table.Cell label="From">{change.from ?? 'Open'}</Table.Cell>
                                    <Table.Cell label="To">{change.to ?? 'Open'}</Table.Cell>
                                </Table.Row>
                            ))}
                        </tbody>
                    </Table>
                )}
            </Card>
        </>
    );
}
