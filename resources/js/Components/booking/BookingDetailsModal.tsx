import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Modal } from '@/Components/ui/Modal';
import type { BookingEvent } from '@/types/booking';
import { bookingStatusVariant } from '@/utils/booking';

interface Props {
    /** The booking clicked on the calendar; null keeps the modal closed. */
    booking: BookingEvent | null;
    /** Why the last attempt to cancel this booking failed. */
    error: string | null;
    onClose: () => void;
    onCancelBooking: (booking: BookingEvent) => void;
}

export function BookingDetailsModal({ booking, error, onClose, onCancelBooking }: Props) {
    return (
        <Modal
            open={Boolean(booking)}
            onClose={onClose}
            title="Booking"
            footer={
                booking && (
                    <>
                        {booking.can_cancel && booking.status !== 'cancelled' && (
                            <Button variant="outline" onClick={() => onCancelBooking(booking)}>
                                Cancel booking
                            </Button>
                        )}
                    </>
                )
            }
        >
            {booking && (
                <div className="d-flex flex-column gap-3">
                    {error && <div style={{ color: 'var(--af-danger)', fontSize: '13px' }}>{error}</div>}

                    <div className="d-flex align-items-center gap-2">
                        <Badge variant={bookingStatusVariant(booking.status)}>{booking.status}</Badge>
                        <Badge variant={booking.is_exclusive ? 'warning' : 'info'}>{booking.is_exclusive ? 'Exclusive' : 'Shared'}</Badge>
                    </div>

                    {booking.tenant_name && <div style={{ fontSize: '13px', color: 'var(--af-label)' }}>Tenant: {booking.tenant_name}</div>}

                    {booking.booking_type_name && <div style={{ fontSize: '14px' }}>Type: {booking.booking_type_name}</div>}
                    {booking.recurrence !== 'none' && (
                        <div style={{ fontSize: '13px', color: 'var(--af-label)' }}>
                            Repeats {booking.recurrence}
                            {booking.recurrence_until && ` until ${booking.recurrence_until}`}
                        </div>
                    )}
                    <div style={{ fontSize: '14px' }}>
                        Price: {booking.price}
                        {Number(booking.discount_amount) > 0 && (
                            <span style={{ color: 'var(--af-label)' }}>
                                {' '}
                                (after {booking.discount_type === 'percent' ? `${Number(booking.discount_value)}%` : booking.discount_amount} discount)
                            </span>
                        )}
                        {booking.payment_method_label && (
                            <span style={{ color: 'var(--af-label)' }}>
                                {' '}
                                · paid by {booking.payment_method_label.toLowerCase()}
                                {booking.payment_reference && ` (ref ${booking.payment_reference})`}
                            </span>
                        )}
                    </div>
                </div>
            )}
        </Modal>
    );
}
