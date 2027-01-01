import { Head, Link, router, usePage } from '@inertiajs/react';
import { Pause, Pencil, Play, Plus, Repeat, Trash2 } from 'lucide-react';
import { MoneyDisplay } from '@/Components/finance/MoneyDisplay';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { useConfirm } from '@/Components/ui/ConfirmProvider';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Pagination } from '@/Components/ui/Pagination';
import { Table } from '@/Components/ui/Table';
import type { Paginated } from '@/types/finance';
import { formatDate, formatDateTime } from '@/utils/finance';

interface RecurringRow {
    id: number;
    description: string;
    reference: string | null;
    frequency: string;
    next_due_date: string;
    end_date: string | null;
    status: 'active' | 'paused' | 'ended';
    amount: number;
    last_run_at: string | null;
    last_error: string | null;
}

const STATUS = {
    active: { label: 'Active', variant: 'success' },
    paused: { label: 'Paused', variant: 'warning' },
    ended: { label: 'Ended', variant: 'neutral' },
} as const;

export default function RecurringIndex({ templates }: { templates: Paginated<RecurringRow> }) {
    const confirm = useConfirm();
    const { auth } = usePage<{ auth: { permissions: string[] } }>().props;
    const canManage = auth.permissions.includes('journals.create');

    async function remove(row: RecurringRow) {
        const confirmed = await confirm(`Delete "${row.description}"? Entries it already posted stay in the ledger.`, {
            confirmLabel: 'Delete',
            variant: 'danger',
        });

        if (confirmed) {
            router.delete(route('recurring-journals.destroy', row.id), { preserveScroll: true });
        }
    }

    const newButton = canManage && (
        <Link href={route('recurring-journals.create')}>
            <Button leadingIcon={<Plus size={16} />}>New Recurring Entry</Button>
        </Link>
    );

    return (
        <>
            <Head title="Recurring Entries" />

            <PageHeader
                title="Recurring Entries"
                subtitle="Journal entries that post themselves on a schedule. Due entries are posted within an hour."
                action={newButton || undefined}
            />

            <Card padded={false}>
                {templates.data.length === 0 ? (
                    <EmptyState
                        icon={<Repeat size={20} />}
                        title="No recurring entries yet"
                        description="Save an entry you make regularly, such as rent, and it will be posted for you."
                        action={newButton || undefined}
                    />
                ) : (
                    <Table cards>
                        <Table.Head>
                            <Table.HeadCell className="ps-3">Description</Table.HeadCell>
                            <Table.HeadCell>Repeats</Table.HeadCell>
                            <Table.HeadCell>Next due</Table.HeadCell>
                            <Table.HeadCell>Last run</Table.HeadCell>
                            <Table.HeadCell>Status</Table.HeadCell>
                            <Table.HeadCell className="text-end">Amount</Table.HeadCell>
                            <Table.HeadCell className="text-end pe-3">Actions</Table.HeadCell>
                        </Table.Head>
                        <tbody>
                            {templates.data.map((row) => (
                                <Table.Row key={row.id}>
                                    <Table.Cell className="ps-3" label="Description">
                                        <div dir="auto">{row.description}</div>
                                        {row.reference && <small className="text-muted">{row.reference}</small>}
                                        {row.last_error && (
                                            <div role="alert" style={{ color: 'var(--af-danger)', fontSize: '12px' }}>
                                                {row.last_error}
                                            </div>
                                        )}
                                    </Table.Cell>
                                    <Table.Cell label="Repeats">
                                        {row.frequency}
                                        {row.end_date && <small className="d-block text-muted">until {formatDate(row.end_date)}</small>}
                                    </Table.Cell>
                                    <Table.Cell label="Next due">{row.status === 'ended' ? '—' : formatDate(row.next_due_date)}</Table.Cell>
                                    <Table.Cell label="Last run">{row.last_run_at ? formatDateTime(row.last_run_at) : 'Never'}</Table.Cell>
                                    <Table.Cell label="Status">
                                        <Badge variant={row.last_error ? 'danger' : STATUS[row.status].variant}>
                                            {row.last_error ? 'Failed' : STATUS[row.status].label}
                                        </Badge>
                                    </Table.Cell>
                                    <Table.Cell className="text-end" label="Amount">
                                        <MoneyDisplay amount={row.amount} />
                                    </Table.Cell>
                                    <Table.Cell className="text-end pe-3" label="Actions">
                                        {canManage && (
                                            <div className="d-flex gap-1 justify-content-end">
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    aria-label={row.status === 'paused' ? 'Resume' : 'Pause'}
                                                    title={row.status === 'paused' ? 'Resume (missed dates are posted)' : 'Pause'}
                                                    onClick={() =>
                                                        router.post(
                                                            route(row.status === 'paused' ? 'recurring-journals.resume' : 'recurring-journals.pause', row.id),
                                                            {},
                                                            { preserveScroll: true },
                                                        )
                                                    }
                                                    disabled={row.status === 'ended'}
                                                >
                                                    {row.status === 'paused' ? <Play size={15} /> : <Pause size={15} />}
                                                </Button>
                                                <Link href={route('recurring-journals.edit', row.id)}>
                                                    <Button variant="ghost" size="sm" aria-label="Edit" title="Edit">
                                                        <Pencil size={15} />
                                                    </Button>
                                                </Link>
                                                <Button variant="ghost" size="sm" aria-label="Delete" title="Delete" onClick={() => remove(row)}>
                                                    <Trash2 size={15} />
                                                </Button>
                                            </div>
                                        )}
                                    </Table.Cell>
                                </Table.Row>
                            ))}
                        </tbody>
                    </Table>
                )}

                <Pagination page={templates} noun="recurring entries" />
            </Card>
        </>
    );
}
