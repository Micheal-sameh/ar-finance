import { Head, router, useForm } from '@inertiajs/react';
import { Landmark, Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { Pagination } from '@/Components/ui/Pagination';
import { AccountPicker } from '@/Components/finance/AccountPicker';
import { PageHeader } from '@/Components/layout/PageHeader';
import { ServiceField } from '@/Components/layout/ServiceField';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { useConfirm } from '@/Components/ui/ConfirmProvider';
import { EmptyState } from '@/Components/ui/EmptyState';
import { ExportButton } from '@/Components/ui/ExportButton';
import { FilterPanel } from '@/Components/ui/FilterPanel';
import { Input } from '@/Components/ui/Input';
import { Modal } from '@/Components/ui/Modal';
import { Select } from '@/Components/ui/Select';
import { Table } from '@/Components/ui/Table';
import type { BankAccount, Paginated } from '@/types/finance';
import { InfoTip } from '@/Components/ui/InfoTip';

interface CurrencyOption {
    code: string;
    name: string;
}

interface Props {
    bankAccounts: Paginated<BankAccount>;
    filters: { currency?: string; search?: string };
    currencyOptions: CurrencyOption[];
    viewingAllTenants: boolean;
}

export default function BankAccountsIndex({ bankAccounts, filters, currencyOptions, viewingAllTenants }: Props) {
    const confirm = useConfirm();
    const [search, setSearch] = useState(filters.search ?? '');
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<BankAccount | null>(null);
    const [serviceId, setServiceId] = useState<number | null>(null);

    const form = useForm<{
        name: string;
        account_id: number | null;
        bank_name: string;
        account_number: string;
        currency: string;
    }>({
        name: '',
        account_id: null,
        bank_name: '',
        account_number: '',
        currency: 'EGP',
    });

    function openCreate() {
        setEditing(null);
        setServiceId(null);
        form.reset();
        form.clearErrors();
        setModalOpen(true);
    }

    function openEdit(bankAccount: BankAccount) {
        setEditing(bankAccount);
        form.setData({
            name: bankAccount.name,
            account_id: bankAccount.account_id,
            bank_name: bankAccount.bank_name ?? '',
            account_number: bankAccount.account_number ?? '',
            currency: bankAccount.currency,
        });
        form.clearErrors();
        setModalOpen(true);
    }

    function submit(e: FormEvent) {
        e.preventDefault();

        form.transform((data) => (editing ? data : { ...data, for_tenant: serviceId }));

        if (editing) {
            form.put(route('bank-accounts.update', editing.id), { onSuccess: () => setModalOpen(false) });
        } else {
            form.post(route('bank-accounts.store'), {
                onSuccess: () => {
                    setModalOpen(false);
                    form.reset();
                },
            });
        }
    }

    async function destroy(bankAccount: BankAccount) {
        if (await confirm(`Delete bank account "${bankAccount.name}"?`, { variant: 'danger', confirmLabel: 'Delete' })) {
            router.delete(route('bank-accounts.destroy', bankAccount.id));
        }
    }

    function runSearch(e: FormEvent) {
        e.preventDefault();
        router.get(route('bank-accounts.index'), { ...filters, search }, { preserveState: true });
    }

    function runFilters(next: Partial<Props['filters']>) {
        router.get(route('bank-accounts.index'), { ...filters, search, ...next }, { preserveState: true });
    }

    function clearFilters() {
        setSearch('');
        router.get(route('bank-accounts.index'), {}, { preserveState: true });
    }

    return (
        <>
            <Head title="Bank Accounts" />

            <PageHeader
                title="Bank Accounts"
                subtitle={
                    viewingAllTenants
                        ? 'Every service’s bank accounts, combined.'
                        : 'Each links to a Chart of Accounts cash/bank account for reconciliation.'
                }
                action={
                    (
                        <div className="d-flex gap-2">
                            {!viewingAllTenants && <ExportButton href={route('bank-accounts.export', filters)} />}
                            <Button leadingIcon={<Plus size={16} />} onClick={openCreate}>
                                New Bank Account
                            </Button>
                        </div>
                    )
                }
            />

            <Card padded={false}>
                <div className="p-3" style={{ borderBottom: '1px solid var(--af-border)' }}>
                    <FilterPanel active={Boolean(filters.currency || filters.search)}>
                        <form onSubmit={runSearch} className="af-filter-bar">
                            <Input
                                placeholder="Search by name…"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                style={{ maxWidth: '240px' }}
                            />
                            <Select
                                value={filters.currency ?? ''}
                                onChange={(e) => runFilters({ currency: e.target.value || undefined })}
                                style={{ maxWidth: '170px' }}
                            >
                                <option value="">All currencies</option>
                                {currencyOptions.map((currency) => (
                                    <option key={currency.code} value={currency.code}>
                                        {currency.code}
                                    </option>
                                ))}
                            </Select>
                            <Button type="submit" variant="outline">
                                Search
                            </Button>
                            {(filters.currency || filters.search) && (
                                <Button type="button" variant="ghost" onClick={clearFilters}>
                                    Clear
                                </Button>
                            )}
                        </form>
                    </FilterPanel>
                </div>

                {bankAccounts.data.length === 0 ? (
                    <EmptyState
                        icon={<Landmark size={20} />}
                        title="No bank accounts yet"
                        description="Add a bank account to start importing and reconciling transactions."
                        action={<Button onClick={openCreate}>New Bank Account</Button>}
                    />
                ) : (
                    <Table cards>
                        <Table.Head>
                            <Table.HeadCell className="ps-3">Name</Table.HeadCell>
                            <Table.HeadCell>GL Account</Table.HeadCell>
                            <Table.HeadCell>Bank</Table.HeadCell>
                            {viewingAllTenants && <Table.HeadCell>Service</Table.HeadCell>}
                            <Table.HeadCell className="text-end pe-3">Actions</Table.HeadCell>
                        </Table.Head>
                        <tbody>
                            {bankAccounts.data.map((bankAccount) => (
                                <Table.Row
                                    key={bankAccount.id}
                                    style={{ cursor: 'pointer' }}
                                    onClick={() => router.get(route('bank-accounts.show', bankAccount.id))}
                                >
                                    <Table.Cell className="ps-3" label="Name">{bankAccount.name}</Table.Cell>
                                    <Table.Cell label="GL Account">{bankAccount.account ? `${bankAccount.account.code} · ${bankAccount.account.name}` : '—'}</Table.Cell>
                                    <Table.Cell label="Bank">{bankAccount.bank_name ?? '—'}</Table.Cell>
                                    {viewingAllTenants && <Table.Cell label="Service">{bankAccount.tenant_name}</Table.Cell>}
                                    {(
                                        <Table.Cell className="text-end pe-3" label="Actions" onClick={(e) => e.stopPropagation()}>
                                            <div className="d-flex justify-content-end gap-1">
                                                <button type="button" className="btn btn-sm p-1" style={{ color: 'var(--af-label)' }} onClick={() => openEdit(bankAccount)} aria-label="Edit">
                                                    <Pencil size={15} />
                                                </button>
                                                <button type="button" className="btn btn-sm p-1" style={{ color: 'var(--af-danger)' }} onClick={() => destroy(bankAccount)} aria-label="Delete">
                                                    <Trash2 size={15} />
                                                </button>
                                            </div>
                                        </Table.Cell>
                                    )}
                                </Table.Row>
                            ))}
                        </tbody>
                    </Table>
                )}

                <Pagination page={bankAccounts} noun="bank accounts" />
            </Card>

            <Modal
                open={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? 'Edit Bank Account' : 'New Bank Account'}
                footer={
                    <>
                        <Button variant="outline" onClick={() => setModalOpen(false)}>
                            Cancel
                        </Button>
                        <Button onClick={submit} loading={form.processing}>
                            {editing ? 'Save changes' : 'Add bank account'}
                        </Button>
                    </>
                }
            >
                <form onSubmit={submit} className="d-flex flex-column gap-3">
                    {viewingAllTenants && !editing && (
                        <ServiceField value={serviceId} onChange={setServiceId} error={(form.errors as Record<string, string>).for_tenant} />
                    )}
                    <Input label="Name" help="A nickname for this bank account, for example Main Checking." value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} placeholder="e.g. Main Checking" />
                    <div>
                        <label className="d-block mb-1" style={{ fontSize: '13px', color: 'var(--af-label)' }}>
                            GL account <InfoTip>The ledger account that holds this bank balance, for example Cash and Bank. Reconciliation compares the statement with this account.</InfoTip>
                        </label>
                        <AccountPicker value={form.data.account_id} tenantId={editing ? (editing as { tenant_id?: number }).tenant_id ?? null : serviceId} onChange={(id) => form.setData('account_id', id)} error={form.errors.account_id} placeholder="e.g. Bank" />
                    </div>
                    <Input label="Bank name" help="The bank that holds the account. For your reference only." value={form.data.bank_name} onChange={(e) => form.setData('bank_name', e.target.value)} error={form.errors.bank_name} />
                    <Input label="Account number" help="The number or IBAN printed on your bank statement. For your reference only." value={form.data.account_number} onChange={(e) => form.setData('account_number', e.target.value)} error={form.errors.account_number} />
                    <Select label="Currency" help="The currency the bank account is held in. Statement lines are read in this currency." value={form.data.currency} onChange={(e) => form.setData('currency', e.target.value)} error={form.errors.currency}>
                        {currencyOptions.map((currency) => (
                            <option key={currency.code} value={currency.code}>
                                {currency.code} — {currency.name}
                            </option>
                        ))}
                    </Select>
                </form>
            </Modal>
        </>
    );
}
