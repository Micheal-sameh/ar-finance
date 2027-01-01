import { Head, Link, router, useForm } from '@inertiajs/react';
import { Check, Link2, Link2Off, Plus, Sparkles } from 'lucide-react';
import { FormEvent, Fragment, useState } from 'react';
import { AccountPicker } from '@/Components/finance/AccountPicker';
import { MoneyDisplay } from '@/Components/finance/MoneyDisplay';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Badge } from '@/Components/ui/Badge';
import { useWriting } from '@/hooks/useWriting';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { useConfirm } from '@/Components/ui/ConfirmProvider';
import { Input } from '@/Components/ui/Input';
import { Select } from '@/Components/ui/Select';
import { Table } from '@/Components/ui/Table';
import type { BankAccount, BankMatchSuggestion, BankReconciliation, BankTransaction, UnmatchedJournalLine } from '@/types/finance';
import { formatDate } from '@/utils/finance';
import { InfoTip } from '@/Components/ui/InfoTip';

interface Props {
    bankAccount: BankAccount;
    transactions: BankTransaction[];
    unmatchedLines: UnmatchedJournalLine[];
    suggestions: BankMatchSuggestion[];
    reconciliations: BankReconciliation[];
    openingBalance: number;
    hasReconciliation: boolean;
    suggestedOpeningBalance: number | null;
    foreignCurrency: boolean;
}

function lineAmount(line: { debit: string; credit: string }): number {
    return parseFloat(line.debit) > 0 ? parseFloat(line.debit) : -parseFloat(line.credit);
}

export default function BankAccountsShow({ bankAccount, transactions, unmatchedLines, suggestions, reconciliations, openingBalance, hasReconciliation, suggestedOpeningBalance, foreignCurrency }: Props) {
    const writing = useWriting();
    const confirm = useConfirm();
    const [activeRow, setActiveRow] = useState<number | null>(null);
    const [mode, setMode] = useState<'match' | 'create'>('match');

    const importForm = useForm({ csv: '' });
    const matchForm = useForm({ journal_line_id: '' as number | '' });
    const createForm = useForm({ offset_account_id: null as number | null, description: '' });

    const reconcileForm = useForm({ statement_date: '', statement_ending_balance: '', opening_balance: '', adjustment_account_id: null as number | null });

    const suggestionByTransaction = new Map(suggestions.map((s) => [s.bank_transaction_id, s]));
    const suggestedLineById = new Map(unmatchedLines.map((l) => [l.id, l]));

    const statementDate = reconcileForm.data.statement_date;
    const statementBalance = parseFloat(reconcileForm.data.statement_ending_balance);
    const opening = hasReconciliation ? openingBalance : parseFloat(reconcileForm.data.opening_balance || String(suggestedOpeningBalance ?? 0));
    const inPeriod = (t: BankTransaction) => statementDate !== '' && t.date.slice(0, 10) <= statementDate;
    const clearedTotal = transactions
        .filter((t) => inPeriod(t) && t.matched_journal_line_id !== null && t.bank_reconciliation_id === null)
        .reduce((sum, t) => sum + parseFloat(t.amount), 0);
    const unmatchedInPeriod = transactions.filter((t) => inPeriod(t) && t.matched_journal_line_id === null).length;
    const difference = statementBalance - (opening + clearedTotal);
    const confidentCount = suggestions.filter((s) => s.confident).length;
    const hasDifference = Math.abs(difference) >= 0.005;
    const needsAdjustment = !foreignCurrency && statementDate !== '' && !Number.isNaN(statementBalance) && unmatchedInPeriod === 0 && hasDifference;
    const canFinish =
        !foreignCurrency &&
        statementDate !== '' &&
        !Number.isNaN(statementBalance) &&
        unmatchedInPeriod === 0 &&
        (!hasDifference || reconcileForm.data.adjustment_account_id !== null);

    const bankBalance = transactions.reduce((sum, t) => sum + parseFloat(t.amount), 0);
    const matchedCount = transactions.filter((t) => t.matched_journal_line_id !== null).length;

    function submitImport(e: FormEvent) {
        e.preventDefault();
        importForm.post(route('bank-accounts.import', bankAccount.id), {
            onSuccess: () => importForm.reset(),
        });
    }

    function submitReconciliation(e: FormEvent) {
        e.preventDefault();
        reconcileForm.post(route('bank-reconciliations.store', bankAccount.id));
    }

    function openMatch(transactionId: number) {
        setActiveRow(transactionId);
        setMode('match');
        matchForm.reset();
        matchForm.clearErrors();
    }

    function openCreate(transactionId: number, description: string) {
        setActiveRow(transactionId);
        setMode('create');
        createForm.setData({ offset_account_id: null, description });
        createForm.clearErrors();
    }

    function submitMatch(e: FormEvent, transactionId: number) {
        e.preventDefault();
        matchForm.post(route('bank-transactions.match', transactionId), {
            onSuccess: () => setActiveRow(null),
        });
    }

    function submitCreate(e: FormEvent, transactionId: number) {
        e.preventDefault();
        createForm.post(route('bank-transactions.create-and-match', transactionId), {
            onSuccess: () => setActiveRow(null),
        });
    }

    async function unmatch(transactionId: number) {
        if (await confirm('Unmatch this transaction?', { variant: 'danger', confirmLabel: 'Unmatch' })) {
            router.post(route('bank-transactions.unmatch', transactionId));
        }
    }

    return (
        <>
            <Head title={bankAccount.name} />

            <PageHeader
                title={bankAccount.name}
                subtitle={bankAccount.account ? `Reconciling against ${bankAccount.account.code} · ${bankAccount.account.name}` : undefined}
                action={
                    confidentCount > 0 ? (
                        <Button
                            variant="outline"
                            leadingIcon={<Sparkles size={14} />}
                            onClick={() => router.post(route('bank-accounts.auto-match', bankAccount.id))}
                        >
                            Auto-match {confidentCount}
                        </Button>
                    ) : undefined
                }
            />

            <div className="row g-3 mb-4">
                <div className="col-md-4">
                    <Card>
                        <div style={{ fontSize: '12px', color: 'var(--af-label)' }}>Imported Balance</div>
                        <div style={{ fontSize: '18px', fontWeight: 600 }}>
                            <MoneyDisplay amount={bankBalance} currency={bankAccount.currency} />
                        </div>
                    </Card>
                </div>
                <div className="col-md-4">
                    <Card>
                        <div style={{ fontSize: '12px', color: 'var(--af-label)' }}>Transactions</div>
                        <div style={{ fontSize: '18px', fontWeight: 600 }}>{transactions.length}</div>
                    </Card>
                </div>
                <div className="col-md-4">
                    <Card>
                        <div style={{ fontSize: '12px', color: 'var(--af-label)' }}>Matched</div>
                        <div style={{ fontSize: '18px', fontWeight: 600 }}>
                            {matchedCount} / {transactions.length}
                        </div>
                    </Card>
                </div>
            </div>

            <Card className="mb-4">
                <div style={{ fontSize: '13px', fontWeight: 600, color: 'var(--af-navy)', marginBottom: '8px' }}>
                    Import Transactions
                </div>
                <form onSubmit={submitImport}>
                    <textarea
                        className="form-control mb-2"
                        style={{ borderRadius: 'var(--af-radius-sm)', fontSize: '13px', fontFamily: 'monospace' }}
                        rows={4}
                        placeholder={'2026-01-05,Customer payment,500\n2026-01-06,Bank fee,-25'}
                        value={importForm.data.csv}
                        onChange={(e) => importForm.setData('csv', e.target.value)}
                    />
                    {importForm.errors.csv && (
                        <div style={{ color: 'var(--af-danger)', fontSize: '12px', marginBottom: '8px' }}>{importForm.errors.csv}</div>
                    )}
                    <div className="d-flex align-items-center justify-content-between">
                        <span style={{ fontSize: '12px', color: 'var(--af-label)' }}>One per line: date,description,amount (negative for withdrawals)</span>
                        <Button type="submit" variant="outline" loading={importForm.processing}>
                            Import
                        </Button>
                    </div>
                </form>
            </Card>

            <Card className="mb-4">
                <div style={{ fontSize: '13px', fontWeight: 600, color: 'var(--af-navy)', marginBottom: '8px' }}>Reconcile Statement</div>
                {foreignCurrency && (
                    <div className="mb-3" style={{ fontSize: '12.5px', color: 'var(--af-danger)' }}>
                        This bank account is not in the ledger currency, so it cannot be reconciled yet.
                    </div>
                )}
                <form onSubmit={submitReconciliation}>
                    <div className="row g-3 align-items-end">
                        <div className="col-md-3">
                            <Input
                                label="Statement date"
                                help="The closing date printed on your bank statement. Everything on or before this date is reconciled."
                                type="date"
                                value={reconcileForm.data.statement_date}
                                onChange={(e) => reconcileForm.setData('statement_date', e.target.value)}
                                error={reconcileForm.errors.statement_date}
                            />
                        </div>
                        <div className="col-md-3">
                            <Input
                                label="Statement ending balance"
                                help="The closing balance printed on your bank statement for that date. Reconciling checks that your books agree with it."
                                type="number"
                                step="0.01"
                                value={reconcileForm.data.statement_ending_balance}
                                onChange={(e) => reconcileForm.setData('statement_ending_balance', e.target.value)}
                                error={reconcileForm.errors.statement_ending_balance}
                            />
                        </div>
                        <div className="col-md-3">
                            {hasReconciliation ? (
                                <div>
                                    <div style={{ fontSize: '12px', fontWeight: 600, color: '#5e6b80', marginBottom: '6px' }}>Opening balance</div>
                                    <MoneyDisplay amount={openingBalance} currency={bankAccount.currency} />
                                </div>
                            ) : (
                                <Input
                                    label="Opening balance"
                                    help="What the bank account held before the first statement line. It defaults to the ledger balance up to that day — type a value only if your bank's figure differs. After your first reconciliation this is filled in automatically from the previous one."
                                    type="number"
                                    step="0.01"
                                    placeholder={(suggestedOpeningBalance ?? 0).toFixed(2)}
                                    value={reconcileForm.data.opening_balance}
                                    onChange={(e) => reconcileForm.setData('opening_balance', e.target.value)}
                                    error={reconcileForm.errors.opening_balance}
                                />
                            )}
                        </div>
                        <div className="col-md-3 d-flex gap-2 justify-content-end">
                            {statementDate !== '' && !Number.isNaN(statementBalance) && (
                                <Link
                                    href={route('bank-reconciliations.preview', {
                                        bank_account: bankAccount.id,
                                        statement_date: statementDate,
                                        statement_ending_balance: statementBalance,
                                    })}
                                    className="btn d-inline-flex align-items-center text-decoration-none"
                                    style={{ fontSize: '12.5px', height: '36px' }}
                                >
                                    Preview report
                                </Link>
                            )}
                            <Button type="submit" disabled={!canFinish} loading={reconcileForm.processing}>
                                Finish
                            </Button>
                        </div>
                    </div>
                    {needsAdjustment && (
                        <div className="mt-3">
                            <label className="d-block mb-1" style={{ fontSize: '13px', color: 'var(--af-label)' }}>
                                Write off the {difference.toFixed(2)} difference to (optional)
                            </label>
                            <AccountPicker
                                value={reconcileForm.data.adjustment_account_id}
                                onChange={(id) => reconcileForm.setData('adjustment_account_id', id)}
                                error={reconcileForm.errors.adjustment_account_id}
                                placeholder="e.g. Bank charges / Miscellaneous"
                            />
                        </div>
                    )}
                </form>
                {statementDate !== '' && !Number.isNaN(statementBalance) && (
                    <div className="d-flex align-items-center gap-3 mt-3" style={{ fontSize: '13px' }}>
                        <span>
                            Difference: <MoneyDisplay amount={difference} currency={bankAccount.currency} />
                        </span>
                        {unmatchedInPeriod > 0 && <Badge variant="warning">{unmatchedInPeriod} unmatched up to this date</Badge>}
                        {unmatchedInPeriod === 0 && Math.abs(difference) < 0.005 && <Badge variant="success">Ready to finish</Badge>}
                    </div>
                )}
                {reconciliations.length > 0 && (
                    <div className="mt-3" style={{ fontSize: '13px' }}>
                        <div style={{ fontWeight: 600, color: 'var(--af-navy)', marginBottom: '4px' }}>History</div>
                        {reconciliations.map((r) => (
                            <div key={r.id} className="d-flex justify-content-between py-1">
                                <Link href={route('bank-reconciliations.show', r.id)}>{formatDate(r.statement_date)}</Link>
                                <span>
                                    <MoneyDisplay amount={r.statement_ending_balance} currency={bankAccount.currency} />
                                    {r.completed_by && <span style={{ color: 'var(--af-label)' }}> · {r.completed_by.name}</span>}
                                </span>
                            </div>
                        ))}
                    </div>
                )}
            </Card>

            <Card padded={false}>
                <Table>
                    <Table.Head>
                        <Table.HeadCell className="ps-3">Date</Table.HeadCell>
                        <Table.HeadCell>Description</Table.HeadCell>
                        <Table.HeadCell className="text-end">Amount</Table.HeadCell>
                        <Table.HeadCell>Status</Table.HeadCell>
                        <Table.HeadCell className="text-end pe-3">Actions</Table.HeadCell>
                    </Table.Head>
                    <tbody>
                        {transactions.map((transaction) => (
                            <Fragment key={transaction.id}>
                                <Table.Row>
                                    <Table.Cell className="ps-3">{formatDate(transaction.date)}</Table.Cell>
                                    <Table.Cell>{transaction.description}</Table.Cell>
                                    <Table.Cell className="text-end">
                                        <MoneyDisplay amount={transaction.amount} currency={bankAccount.currency} />
                                    </Table.Cell>
                                    <Table.Cell>
                                        {transaction.bank_reconciliation_id ? (
                                            <Badge variant="info">Reconciled</Badge>
                                        ) : transaction.matched_journal_line_id ? (
                                            <Badge variant="success">Matched</Badge>
                                        ) : (
                                            <Badge variant="warning">Unmatched</Badge>
                                        )}
                                        {!transaction.matched_journal_line_id && suggestionByTransaction.has(transaction.id) && (
                                            <div style={{ fontSize: '11px', color: 'var(--af-label)', marginTop: '4px' }}>
                                                Suggested: {suggestedLineById.get(suggestionByTransaction.get(transaction.id)!.journal_line_id)?.journal_entry?.description}
                                            </div>
                                        )}
                                    </Table.Cell>
                                    <Table.Cell className="text-end pe-3">
                                        {transaction.bank_reconciliation_id ? null : transaction.matched_journal_line_id ? (
                                            <button
                                                type="button"
                                                className="btn btn-sm p-1"
                                                style={{ color: 'var(--af-label)' }}
                                                disabled={writing}
                                                onClick={() => unmatch(transaction.id)}
                                                aria-label="Unmatch"
                                            >
                                                <Link2Off size={15} />
                                            </button>
                                        ) : (
                                            <div className="d-flex justify-content-end gap-1">
                                                {suggestionByTransaction.has(transaction.id) && (
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm p-1"
                                                        style={{ color: 'var(--af-success)' }}
                                                        disabled={writing}
                                                        onClick={() =>
                                                            router.post(route('bank-transactions.match', transaction.id), {
                                                                journal_line_id: suggestionByTransaction.get(transaction.id)!.journal_line_id,
                                                            })
                                                        }
                                                        aria-label="Accept suggested match"
                                                    >
                                                        <Check size={15} />
                                                    </button>
                                                )}
                                                <button
                                                    type="button"
                                                    className="btn btn-sm p-1"
                                                    style={{ color: 'var(--af-primary)' }}
                                                    onClick={() => openMatch(transaction.id)}
                                                    aria-label="Match to existing entry"
                                                >
                                                    <Link2 size={15} />
                                                </button>
                                                <button
                                                    type="button"
                                                    className="btn btn-sm p-1"
                                                    style={{ color: 'var(--af-primary)' }}
                                                    onClick={() => openCreate(transaction.id, transaction.description)}
                                                    aria-label="Create and match"
                                                >
                                                    <Plus size={15} />
                                                </button>
                                            </div>
                                        )}
                                    </Table.Cell>
                                </Table.Row>
                                {activeRow === transaction.id && mode === 'match' && (
                                    <tr>
                                        <td colSpan={5} className="ps-3 pe-3 pb-3">
                                            <form onSubmit={(e) => submitMatch(e, transaction.id)} className="d-flex align-items-end gap-2">
                                                <div style={{ flex: 1 }}>
                                                    <Select
                                                        label="Match to journal line"
                                                        value={matchForm.data.journal_line_id}
                                                        onChange={(e) => matchForm.setData('journal_line_id', e.target.value ? Number(e.target.value) : '')}
                                                        error={matchForm.errors.journal_line_id}
                                                    >
                                                        <option value="">Select a posted journal line…</option>
                                                        {unmatchedLines.map((line) => (
                                                            <option key={line.id} value={line.id}>
                                                                {line.journal_entry?.date} · {line.journal_entry?.description} ·{' '}
                                                                {lineAmount(line) >= 0 ? '+' : ''}
                                                                {lineAmount(line).toFixed(2)}
                                                            </option>
                                                        ))}
                                                    </Select>
                                                </div>
                                                <Button type="submit" size="sm" leadingIcon={<Check size={14} />} loading={matchForm.processing}>
                                                    Match
                                                </Button>
                                                <Button type="button" variant="ghost" size="sm" onClick={() => setActiveRow(null)}>
                                                    Cancel
                                                </Button>
                                            </form>
                                        </td>
                                    </tr>
                                )}
                                {activeRow === transaction.id && mode === 'create' && (
                                    <tr>
                                        <td colSpan={5} className="ps-3 pe-3 pb-3">
                                            <form onSubmit={(e) => submitCreate(e, transaction.id)} className="d-flex align-items-end gap-2">
                                                <div style={{ flex: 1 }}>
                                                    <label className="d-block mb-1" style={{ fontSize: '13px', color: 'var(--af-label)' }}>
                                                        Offset account <InfoTip>The other side of the entry, for example Bank Charges for a fee. The bank account is the first side.</InfoTip>
                                                    </label>
                                                    <AccountPicker
                                                        value={createForm.data.offset_account_id}
                                                        onChange={(id) => createForm.setData('offset_account_id', id)}
                                                        error={createForm.errors.offset_account_id}
                                                        placeholder="e.g. Bank Fees Expense"
                                                    />
                                                </div>
                                                <div style={{ flex: 1 }}>
                                                    <label className="d-block mb-1" style={{ fontSize: '13px', color: 'var(--af-label)' }}>
                                                        Description <InfoTip>A short note for the new journal entry.</InfoTip>
                                                    </label>
                                                    <input
                                                        type="text"
                                                        className="form-control"
                                                        style={{ borderRadius: 'var(--af-radius-sm)', fontSize: '14px' }}
                                                        value={createForm.data.description}
                                                        onChange={(e) => createForm.setData('description', e.target.value)}
                                                    />
                                                </div>
                                                <Button type="submit" size="sm" leadingIcon={<Check size={14} />} loading={createForm.processing}>
                                                    Post & Match
                                                </Button>
                                                <Button type="button" variant="ghost" size="sm" onClick={() => setActiveRow(null)}>
                                                    Cancel
                                                </Button>
                                            </form>
                                        </td>
                                    </tr>
                                )}
                            </Fragment>
                        ))}
                    </tbody>
                </Table>
            </Card>
        </>
    );
}
