import { ReceiptBookDetailsView } from '@/Components/finance/ReceiptBookDetailsView';
import type { ReceiptBookDetails } from '@/types/finance';

export default function PlatformReceiptBookShow(props: ReceiptBookDetails) {
    return <ReceiptBookDetailsView {...props} showRoute={route('platform.receipt-books.show', props.book.id)} backRoute={route('platform.receipt-books.index')} linkEntries />;
}
