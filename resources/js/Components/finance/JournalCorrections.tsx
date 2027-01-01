import { Link, useForm, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import { Button } from '@/Components/ui/Button';
import { Input } from '@/Components/ui/Input';
import { Modal } from '@/Components/ui/Modal';
import type { JournalEntry } from '@/types/finance';

/** How an entry relates to its corrections, as worked out by the server. */
export interface JournalCorrection {
    is_manual: boolean;
    reversal_of_id: number | null;
    reversed_by_id: number | null;
    /** Why a manual, not yet reversed entry cannot be reversed. */
    blocked_reason: string | null;
}

/** "Reverse" and "Copy and correct" for a manual entry. */
export function JournalActions({ entry, correction }: { entry: JournalEntry & { tenant_id?: number }; correction: JournalCorrection }) {
    const { auth } = usePage<{ auth: { permissions: string[] } }>().props;
    const [open, setOpen] = useState(false);
    const form = useForm({ date: new Date().toLocaleDateString('en-CA') });

    if (!correction.is_manual || !auth.permissions.includes('journals.create')) {
        return null;
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(route('journals.reverse', entry.id), { onSuccess: () => setOpen(false) });
    }

    return (
        <>
            {correction.reversed_by_id === null && correction.blocked_reason === null && (
                <Button variant="outline" size="sm" onClick={() => setOpen(true)}>
                    Reverse
                </Button>
            )}
            <Link
                className="btn btn-sm btn-outline-secondary"
                href={route('journals.create', { copy: entry.id, for_tenant: entry.tenant_id })}
            >
                Copy and correct
            </Link>

            <Modal
                open={open}
                onClose={() => setOpen(false)}
                title={`Reverse entry #${entry.id}`}
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setOpen(false)}>
                            Cancel
                        </Button>
                        <Button size="sm" type="submit" form="reverse-journal" loading={form.processing}>
                            Post reversal
                        </Button>
                    </>
                }
            >
                <p style={{ fontSize: '13px' }}>
                    This posts a second entry with the debits and credits swapped. Both entries stay in your books.
                </p>
                <form id="reverse-journal" onSubmit={submit}>
                    <Input
                        type="date"
                        name="date"
                        label="Reversal date"
                        help="The date of the reversing entry. Reports for that date will show the original being cancelled."
                        value={form.data.date}
                        onChange={(e) => form.setData('date', e.target.value)}
                        error={form.errors.date}
                        required
                    />
                </form>
            </Modal>
        </>
    );
}

/** The links between an entry and its reversal, and why reversing is unavailable. */
export function JournalCorrectionLinks({ correction }: { correction: JournalCorrection }) {
    const { reversal_of_id: reversalOf, reversed_by_id: reversedBy, blocked_reason: blockedReason } = correction;

    if (reversalOf === null && reversedBy === null && blockedReason === null) {
        return null;
    }

    return (
        <p className="mb-3" style={{ fontSize: '13px', color: 'var(--af-label)' }}>
            {reversalOf !== null && (
                <>
                    This entry reverses <Link href={route('journals.show', reversalOf)}>entry #{reversalOf}</Link>.
                </>
            )}
            {reversedBy !== null && (
                <>
                    This entry was reversed by <Link href={route('journals.show', reversedBy)}>entry #{reversedBy}</Link>.
                </>
            )}
            {blockedReason}
        </p>
    );
}
