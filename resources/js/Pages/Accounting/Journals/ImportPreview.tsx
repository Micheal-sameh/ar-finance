import { Head, Link, router, usePoll } from '@inertiajs/react';
import { Check, Save } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ForeignAmount } from '@/Components/finance/ForeignAmount';
import { MoneyDisplay } from '@/Components/finance/MoneyDisplay';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Table } from '@/Components/ui/Table';
import type { Variant } from '@/theme';
import { formatDate } from '@/utils/finance';

interface PreviewLine {
    account: string;
    cost_center: string | null;
    description: string | null;
    debit: number;
    credit: number;
    currency?: string | null;
    exchange_rate?: number | null;
    foreign_amount?: number | null;
}

interface PreviewEntry {
    date: string;
    description: string;
    reference: string | null;
    total: number;
    lines: PreviewLine[];
}

interface JournalImportState {
    id: number;
    status: 'previewed' | 'processing' | 'completed' | 'failed';
    status_label: string;
    can_save: boolean;
    entries_total: number;
    entries_processed: number;
    percent: number;
    errors: string[];
    preview: PreviewEntry[];
}

interface Props {
    import: JournalImportState;
}

const STATUS_VARIANT: Record<JournalImportState['status'], Variant> = {
    previewed: 'info',
    processing: 'warning',
    completed: 'success',
    failed: 'danger',
};

export default function JournalsImportPreview({ import: data }: Props) {
    const [saving, setSaving] = useState(false);
    const processing = data.status === 'processing';

    // Poll the import's state while the queued job is posting it.
    const { start, stop } = usePoll(1000, { only: ['import'] }, { autoStart: false });

    useEffect(() => {
        if (processing) {
            start();
        } else {
            stop();
        }

        return stop;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [processing]);

    function save() {
        setSaving(true);
        router.post(route('journals.import.confirm', data.id), {}, { onFinish: () => setSaving(false) });
    }

    return (
        <>
            <Head title="Import Journal Entries" />

            <PageHeader
                title="Import Journal Entries"
                subtitle={
                    data.status === 'previewed'
                        ? 'Review what will be posted. Nothing is saved until you press Save.'
                        : 'Posting the imported entries to the ledger.'
                }
                action={
                    <div className="d-flex align-items-center gap-2">
                        <Badge variant={STATUS_VARIANT[data.status]}>{data.status_label}</Badge>
                        {data.can_save && (
                            <>
                                <Link href={route('journals.index')}>
                                    <Button variant="outline">Cancel</Button>
                                </Link>
                                <Button leadingIcon={<Save size={16} />} onClick={save} disabled={saving}>
                                    Save {data.entries_total} {data.entries_total === 1 ? 'entry' : 'entries'}
                                </Button>
                            </>
                        )}
                        {(data.status === 'completed' || data.status === 'failed') && (
                            <Link href={route('journals.index')}>
                                <Button variant="outline">Back to journal entries</Button>
                            </Link>
                        )}
                    </div>
                }
            />

            {(processing || data.status === 'completed') && (
                <Card className="mb-3">
                    <div className="d-flex justify-content-between mb-2" style={{ fontSize: '13px' }}>
                        <span style={{ fontWeight: 600 }}>
                            {data.status === 'completed' ? (
                                <>
                                    <Check size={14} /> All {data.entries_total} entries posted
                                </>
                            ) : (
                                `Posting entry ${Math.min(data.entries_processed + 1, data.entries_total)} of ${data.entries_total}…`
                            )}
                        </span>
                        <span style={{ color: 'var(--af-label)' }}>{data.percent}%</span>
                    </div>
                    <div
                        role="progressbar"
                        aria-valuemin={0}
                        aria-valuemax={100}
                        aria-valuenow={data.percent}
                        style={{ height: '10px', borderRadius: '999px', background: 'var(--af-border)', overflow: 'hidden' }}
                    >
                        <div
                            style={{
                                height: '100%',
                                width: `${data.percent}%`,
                                background: data.status === 'completed' ? 'var(--af-success)' : 'var(--af-primary)',
                                transition: 'width 0.4s ease',
                            }}
                        />
                    </div>
                    {processing && (
                        <div className="mt-2" style={{ fontSize: '12px', color: 'var(--af-label)' }}>
                            You can leave this page; posting continues in the background.
                        </div>
                    )}
                </Card>
            )}

            {data.status === 'failed' && (
                <Card className="mb-3">
                    <div style={{ color: 'var(--af-danger)', fontWeight: 600, marginBottom: '8px' }}>
                        The import failed and nothing was posted.
                    </div>
                    <div style={{ whiteSpace: 'pre-line', fontSize: '13px' }}>{data.errors.join('\n')}</div>
                </Card>
            )}

            <Card padded={false}>
                <Table>
                    <Table.Head>
                        <Table.HeadCell className="ps-3">Entry</Table.HeadCell>
                        <Table.HeadCell>Account</Table.HeadCell>
                        <Table.HeadCell>Cost center</Table.HeadCell>
                        <Table.HeadCell className="text-end">Debit</Table.HeadCell>
                        <Table.HeadCell className="text-end pe-3">Credit</Table.HeadCell>
                    </Table.Head>
                    <tbody>
                        {data.preview.map((entry, index) => (
                            <PreviewEntryRows key={index} entry={entry} />
                        ))}
                    </tbody>
                </Table>
            </Card>
        </>
    );
}

function PreviewEntryRows({ entry }: { entry: PreviewEntry }) {
    return (
        <>
            <Table.Row style={{ background: 'var(--af-surface-alt, #F7F9FA)', fontWeight: 600 }}>
                <Table.Cell className="ps-3" colSpan={3}>
                    {entry.description}
                    <span style={{ fontWeight: 400, color: 'var(--af-label)' }}>
                        {' '}
                        · {formatDate(entry.date)}
                        {entry.reference ? ` · ${entry.reference}` : ''}
                    </span>
                </Table.Cell>
                <Table.Cell className="text-end">
                    <MoneyDisplay amount={entry.total} />
                </Table.Cell>
                <Table.Cell className="text-end pe-3">
                    <MoneyDisplay amount={entry.total} />
                </Table.Cell>
            </Table.Row>
            {entry.lines.map((line, index) => (
                <Table.Row key={index}>
                    <Table.Cell className="ps-3" />
                    <Table.Cell>
                        {line.account}
                        {line.currency && (
                            <div>
                                <ForeignAmount amount={line.foreign_amount!} currency={line.currency} rate={line.exchange_rate!} />
                            </div>
                        )}
                    </Table.Cell>
                    <Table.Cell>{line.cost_center ?? '—'}</Table.Cell>
                    <Table.Cell className="text-end">{line.debit > 0 && <MoneyDisplay amount={line.debit} />}</Table.Cell>
                    <Table.Cell className="text-end pe-3">{line.credit > 0 && <MoneyDisplay amount={line.credit} />}</Table.Cell>
                </Table.Row>
            ))}
        </>
    );
}
