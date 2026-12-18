import { Head, Link, router } from '@inertiajs/react';
import { BookOpen, Eye } from 'lucide-react';
import { ReceiptBookFilters } from '@/Components/finance/ReceiptBookFilters';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Badge } from '@/Components/ui/Badge';
import { Card } from '@/Components/ui/Card';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Table } from '@/Components/ui/Table';
import type { ReceiptBook, ReceiptBookFilters as Filters } from '@/types/finance';

interface Props {
    books: ReceiptBook[];
    filters: Filters;
}

export default function ReceiptBooksIndex({ books, filters }: Props) {
    const filtered = Object.values(filters).some(Boolean);

    return (
        <>
            <Head title="Receipt Books" />

            <PageHeader title="Receipt Books" subtitle="The receipt books the platform admin has given to this service. They can only be changed by the platform admin." />

            <Card padded={false}>
                <ReceiptBookFilters filters={filters} routeName="receipt-books.index" />

                {books.length === 0 ? (
                    <EmptyState
                        icon={<BookOpen size={20} />}
                        title={filtered ? 'No receipt books match these filters' : 'No receipt books yet'}
                        description={filtered ? 'Change or clear the filters to see more.' : 'The platform admin has not given this service a receipt book.'}
                    />
                ) : (
                    <Table cards>
                        <Table.Head>
                            <Table.HeadCell className="ps-3">Book number</Table.HeadCell>
                            <Table.HeadCell>Serials</Table.HeadCell>
                            <Table.HeadCell>Total</Table.HeadCell>
                            <Table.HeadCell>Used</Table.HeadCell>
                            <Table.HeadCell>Unused</Table.HeadCell>
                            <Table.HeadCell className="text-end pe-3">Details</Table.HeadCell>
                        </Table.Head>
                        <tbody>
                            {books.map((book) => (
                                <Table.Row key={book.id} style={{ cursor: 'pointer' }} onClick={() => router.get(route('receipt-books.show', book.id))}>
                                    <Table.Cell className="ps-3" label="Book number">
                                        <Link href={route('receipt-books.show', book.id)}>{book.book_number}</Link>
                                    </Table.Cell>
                                    <Table.Cell label="Serials">
                                        {book.serial_from} – {book.serial_to}
                                    </Table.Cell>
                                    <Table.Cell label="Total">{book.total}</Table.Cell>
                                    <Table.Cell label="Used">{book.used}</Table.Cell>
                                    <Table.Cell label="Unused">
                                        <Badge variant={book.unused === 0 ? 'neutral' : 'success'}>{book.unused}</Badge>
                                    </Table.Cell>
                                    <Table.Cell className="text-end pe-3" label="Details">
                                        <Link
                                            href={route('receipt-books.show', book.id)}
                                            className="btn btn-sm p-1"
                                            style={{ color: 'var(--af-label)' }}
                                            aria-label="View details"
                                            title="View details"
                                            onClick={(e) => e.stopPropagation()}
                                        >
                                            <Eye size={15} />
                                        </Link>
                                    </Table.Cell>
                                </Table.Row>
                            ))}
                        </tbody>
                    </Table>
                )}
            </Card>
        </>
    );
}
