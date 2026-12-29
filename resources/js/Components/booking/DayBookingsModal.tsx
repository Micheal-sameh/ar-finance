import { CalendarClock } from 'lucide-react';
import { Badge } from '@/Components/ui/Badge';
import { Card } from '@/Components/ui/Card';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Modal } from '@/Components/ui/Modal';
import type { BookingEvent } from '@/types/booking';
import { bookingStatusVariant, groupByTenant } from '@/utils/booking';

interface Props {
    /** The day being viewed; null keeps the modal closed. */
    date: string | null;
    bookings: BookingEvent[];
    loading: boolean;
    error: string | null;
    onClose: () => void;
}

function formatTime(value: string): string {
    return new Date(value).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
}

/** A day's bookings grouped by service, for a Platform Admin's combined view. */
export function DayBookingsModal({ date, bookings, loading, error, onClose }: Props) {
    return (
        <Modal open={Boolean(date)} onClose={onClose} title={date ? `Bookings on ${date}` : 'Bookings'}>
            {loading ? (
                <div style={{ fontSize: '13px', color: 'var(--af-label)' }}>Loading…</div>
            ) : error ? (
                <div style={{ color: 'var(--af-danger)', fontSize: '13px' }}>{error}</div>
            ) : bookings.length === 0 ? (
                <EmptyState icon={<CalendarClock size={20} />} title="No bookings that day" />
            ) : (
                <div className="d-flex flex-column gap-3">
                    {Object.entries(groupByTenant(bookings)).map(([tenant, tenantBookings]) => (
                        <Card key={tenant} padded={false}>
                            <div
                                className="px-3 py-2"
                                style={{ borderBottom: '1px solid var(--af-border)', fontWeight: 600, fontSize: '14px', color: 'var(--af-navy)' }}
                            >
                                {tenant}
                            </div>
                            <div className="d-flex flex-column">
                                {tenantBookings.map((booking, index) => (
                                    <div
                                        key={booking.id}
                                        className="px-3 py-2 d-flex align-items-center justify-content-between gap-2"
                                        style={index < tenantBookings.length - 1 ? { borderBottom: '1px solid var(--af-border)' } : undefined}
                                    >
                                        <div>
                                            <div style={{ fontSize: '13px' }}>{booking.title}</div>
                                            <div style={{ fontSize: '12px', color: 'var(--af-label)' }}>
                                                {formatTime(booking.start)} – {formatTime(booking.end)}
                                            </div>
                                        </div>
                                        <Badge variant={bookingStatusVariant(booking.status)}>{booking.status}</Badge>
                                    </div>
                                ))}
                            </div>
                        </Card>
                    ))}
                </div>
            )}
        </Modal>
    );
}
