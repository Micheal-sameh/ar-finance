import { Head, Link, router, useForm } from '@inertiajs/react';
import { BookOpen, Eye, Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { ReceiptBookFilters } from '@/Components/finance/ReceiptBookFilters';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { useConfirm } from '@/Components/ui/ConfirmProvider';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Input } from '@/Components/ui/Input';
import { Modal } from '@/Components/ui/Modal';
import { Select } from '@/Components/ui/Select';
import { Table } from '@/Components/ui/Table';
import type { ReceiptBook, ReceiptBookFilters as Filters } from '@/types/finance';

interface Props {
    books: ReceiptBook[];
    services: { id: number; name: string }[];
    filters: Filters;
}

export default function ReceiptBooksIndex({ books, services, filters }: Props) {
    const confirm = useConfirm();
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<ReceiptBook | null>(null);
    const form = useForm<{ tenant_id: string; book_number: string; serial_from: string; serial_to: string; receipt_book?: string }>({ tenant_id: '', book_number: '', serial_from: '', serial_to: '' });

    function openCreate() {
        setEditing(null);
        form.setData({ tenant_id: '', book_number: '', serial_from: '', serial_to: '' });
        form.clearErrors();
        setModalOpen(true);
    }

    function openEdit(book: ReceiptBook) {
        setEditing(book);
        form.setData({ tenant_id: String(book.tenant_id), book_number: String(book.book_number), serial_from: String(book.serial_from), serial_to: String(book.serial_to) });
        form.clearErrors();
        setModalOpen(true);
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => setModalOpen(false) };

        if (editing) {
            form.put(route('platform.tenants.receipt-books.update', [editing.tenant_id, editing.id]), options);
        } else if (form.data.tenant_id) {
            form.post(route('platform.tenants.receipt-books.store', form.data.tenant_id), options);
        } else {
            form.setError('tenant_id', 'Choose the service this book is given to.');
        }
    }

    async function remove(book: ReceiptBook) {
        if (await confirm(`Remove book ${book.book_number} (${book.serial_from}–${book.serial_to}) from ${book.tenant?.name}?`, { title: 'Remove receipt book', confirmLabel: 'Remove', variant: 'danger' })) {
            router.delete(route('platform.tenants.receipt-books.destroy', [book.tenant_id, book.id]), { preserveScroll: true });
        }
    }

    return (
        <>
            <Head title="Receipt Books" />

            <PageHeader
                title="Receipt Books"
                subtitle="Give each service its receipt books: the book's own number and the serial range printed in it. Service admins can see their books but not change them."
                action={
                    <Button leadingIcon={<Plus size={16} />} onClick={openCreate}>
                        New Receipt Book
                    </Button>
                }
            />

            <Card padded={false}>
                <ReceiptBookFilters filters={filters} routeName="platform.receipt-books.index" services={services} />
                {books.length === 0 ? (
                    <EmptyState icon={<BookOpen size={20} />} title={Object.values(filters).some(Boolean) ? 'No receipt books match these filters' : 'No receipt books yet'} description={Object.values(filters).some(Boolean) ? 'Change or clear the filters to see more.' : 'Give the first service a receipt book to get started.'} action={Object.values(filters).some(Boolean) ? undefined : <Button onClick={openCreate}>New Receipt Book</Button>} />
                ) : (
                    <Table cards>
                        <Table.Head>
                            <Table.HeadCell className="ps-3">Service</Table.HeadCell>
                            <Table.HeadCell>Book number</Table.HeadCell>
                            <Table.HeadCell>Serials</Table.HeadCell>
                            <Table.HeadCell>Total</Table.HeadCell>
                            <Table.HeadCell>Used</Table.HeadCell>
                            <Table.HeadCell>Unused</Table.HeadCell>
                            <Table.HeadCell className="text-end pe-3">Actions</Table.HeadCell>
                        </Table.Head>
                        <tbody>
                            {books.map((book) => (
                                <Table.Row key={book.id} style={{ cursor: 'pointer' }} onClick={() => router.visit(route('platform.receipt-books.show', book.id))}>
                                    <Table.Cell className="ps-3" label="Service">
                                        {book.tenant?.name}
                                    </Table.Cell>
                                    <Table.Cell label="Book number">{book.book_number}</Table.Cell>
                                    <Table.Cell label="Serials">
                                        {book.serial_from} – {book.serial_to}
                                    </Table.Cell>
                                    <Table.Cell label="Total">{book.total}</Table.Cell>
                                    <Table.Cell label="Used">{book.used}</Table.Cell>
                                    <Table.Cell label="Unused">
                                        <Badge variant={book.unused === 0 ? 'neutral' : 'success'}>{book.unused}</Badge>
                                    </Table.Cell>
                                    <Table.Cell className="text-end pe-3" label="Actions" onClick={(e: React.MouseEvent) => e.stopPropagation()}>
                                        <div className="d-flex justify-content-end gap-1">
                                            <Link href={route('platform.receipt-books.show', book.id)} className="btn btn-sm p-1" style={{ color: 'var(--af-label)' }} aria-label="View details" title="View details">
                                                <Eye size={15} />
                                            </Link>
                                            <button type="button" className="btn btn-sm p-1" style={{ color: 'var(--af-label)' }} onClick={() => openEdit(book)} aria-label="Edit">
                                                <Pencil size={15} />
                                            </button>
                                            <button type="button" className="btn btn-sm p-1" style={{ color: 'var(--af-danger)' }} onClick={() => remove(book)} aria-label="Remove">
                                                <Trash2 size={15} />
                                            </button>
                                        </div>
                                    </Table.Cell>
                                </Table.Row>
                            ))}
                        </tbody>
                    </Table>
                )}
            </Card>

            <Modal
                open={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? 'Edit Receipt Book' : 'New Receipt Book'}
                footer={
                    <>
                        <Button variant="outline" onClick={() => setModalOpen(false)}>
                            Cancel
                        </Button>
                        <Button onClick={submit} loading={form.processing}>
                            {editing ? 'Save changes' : 'Add book'}
                        </Button>
                    </>
                }
            >
                <form onSubmit={submit} className="d-flex flex-column gap-3">
                    {form.errors.receipt_book && (
                        <div role="alert" style={{ color: 'var(--af-danger)', fontSize: '13px', border: '1px solid var(--af-danger)', borderRadius: 'var(--af-radius-sm)', padding: '8px 12px' }}>
                            {form.errors.receipt_book}
                        </div>
                    )}
                    <Select
                        label="Service"
                        name="tenant_id"
                        value={form.data.tenant_id}
                        disabled={editing !== null}
                        onChange={(e) => form.setData('tenant_id', e.target.value)}
                        error={form.errors.tenant_id}
                        help="The service this book is given to. It can't be changed once the book is saved; remove the book and add it to the other service instead."
                    >
                        <option value="">Choose a service…</option>
                        {services.map((service) => (
                            <option key={service.id} value={service.id}>
                                {service.name}
                            </option>
                        ))}
                    </Select>
                    <Input
                        label="Book number"
                        type="number"
                        min={1}
                        help="The number printed on the book itself. Each book number can be given to one service only."
                        value={form.data.book_number}
                        onChange={(e) => form.setData('book_number', e.target.value)}
                        error={form.errors.book_number}
                    />
                    <div className="d-flex flex-column gap-3">
                        <div>
                            <Input
                                label="Serial from"
                                type="number"
                                min={0}
                                help="The first serial number printed in this book. It cannot fall inside a range already given to any service."
                                value={form.data.serial_from}
                                onChange={(e) => form.setData('serial_from', e.target.value)}
                                error={form.errors.serial_from}
                            />
                        </div>
                        <div>
                            <Input
                                label="Serial to"
                                type="number"
                                min={0}
                                help="The last serial number printed in this book. It must be the same as or higher than the first serial, and the range cannot overlap another book."
                                value={form.data.serial_to}
                                onChange={(e) => form.setData('serial_to', e.target.value)}
                                error={form.errors.serial_to}
                            />
                        </div>
                    </div>
                </form>
            </Modal>
        </>
    );
}
