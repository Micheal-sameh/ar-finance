import { ReceiptBookDetailsView } from '@/Components/finance/ReceiptBookDetailsView';
import type { ReceiptBookDetails } from '@/types/finance';

export default function ReceiptBookShow(props: ReceiptBookDetails) {
    return <ReceiptBookDetailsView {...props} showRoute={route('receipt-books.show', props.book.id)} backRoute={route('receipt-books.index')} linkEntries />;
}
