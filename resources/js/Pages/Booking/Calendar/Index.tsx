import type { EventClickArg } from '@fullcalendar/core';
import dayGridPlugin from '@fullcalendar/daygrid';
import interactionPlugin, { type DateClickArg } from '@fullcalendar/interaction';
import FullCalendar from '@fullcalendar/react';
import timeGridPlugin from '@fullcalendar/timegrid';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { BookingDetailsModal } from '@/Components/booking/BookingDetailsModal';
import { DayBookingsModal } from '@/Components/booking/DayBookingsModal';
import { NewBookingModal } from '@/Components/booking/NewBookingModal';
import { PageHeader } from '@/Components/layout/PageHeader';
import { Card } from '@/Components/ui/Card';
import { useBookingFeed } from '@/hooks/useBookingFeed';
import { useBookingForm } from '@/hooks/useBookingForm';
import { useDayBookings } from '@/hooks/useDayBookings';
import type { BookingEvent, PaymentAccountOptions } from '@/types/booking';

const PLUGINS = [dayGridPlugin, timeGridPlugin, interactionPlugin];
const VIEW_SWITCHER = 'dayGridMonth,timeGridWeek,timeGridDay';

interface Props {
    viewingAllTenants: boolean;
    paymentAccounts: PaymentAccountOptions;
}

export default function CalendarIndex({ viewingAllTenants, paymentAccounts }: Props) {
    const [isNarrowScreen] = useState(() => typeof window !== 'undefined' && window.matchMedia('(max-width: 767.98px)').matches);
    const [selectedEvent, setSelectedEvent] = useState<BookingEvent | null>(null);
    const [cancelError, setCancelError] = useState<string | null>(null);

    const { calendarRef, loadEvents, refetch, addPending } = useBookingFeed();
    const form = useBookingForm({ paymentAccounts, onBooked: addPending });
    const dayView = useDayBookings();

    function showDetails(booking: BookingEvent | null) {
        setCancelError(null);
        setSelectedEvent(booking);
    }

    function cancelBooking(booking: BookingEvent) {
        setCancelError(null);
        router.post(route('bookings.cancel', booking.id), {}, {
            preserveState: true,
            preserveScroll: true,
            onSuccess: (page) => {
                const flashError = (page.props.flash as { error?: string } | undefined)?.error;

                if (flashError) {
                    setCancelError(flashError);
                    return;
                }

                showDetails(null);
                refetch();
            },
        });
    }

    return (
        <>
            <Head title="Booking Calendar" />

            <PageHeader
                title="Booking Calendar"
                subtitle={
                    viewingAllTenants
                        ? 'Every service’s bookings, combined. Pick an item to book it in its own service; click a day in month view to see that day’s bookings.'
                        : 'Select a time slot on the calendar to book it.'
                }
            />

            <Card padded={false}>
                <div className="p-3">
                    <FullCalendar
                        ref={calendarRef}
                        plugins={PLUGINS}
                        initialView={isNarrowScreen ? 'timeGridDay' : 'timeGridWeek'}
                        headerToolbar={
                            isNarrowScreen
                                ? { left: 'prev,next', center: 'title', right: 'today' }
                                : { left: 'prev,next today', center: 'title', right: VIEW_SWITCHER }
                        }
                        footerToolbar={isNarrowScreen ? { center: VIEW_SWITCHER } : undefined}
                        titleFormat={isNarrowScreen ? { month: 'short', day: 'numeric', year: 'numeric' } : undefined}
                        dayHeaderFormat={isNarrowScreen ? { weekday: 'short', day: 'numeric' } : undefined}
                        selectable
                        select={(info) => {
                            form.open(info);
                            info.view.calendar.unselect();
                        }}
                        // A Platform Admin's month view is read-only, so a day click opens that day's bookings instead of starting one.
                        views={viewingAllTenants ? { dayGridMonth: { selectable: false } } : undefined}
                        dateClick={viewingAllTenants ? (info: DateClickArg) => info.view.type === 'dayGridMonth' && dayView.open(info.dateStr) : undefined}
                        eventClick={(info: EventClickArg) => showDetails(info.event.extendedProps as BookingEvent)}
                        height="auto"
                        slotMinTime="06:00:00"
                        slotMaxTime="22:00:00"
                        events={loadEvents}
                    />
                </div>
            </Card>

            <NewBookingModal form={form} viewingAllTenants={viewingAllTenants} />
            <BookingDetailsModal booking={selectedEvent} error={cancelError} onClose={() => showDetails(null)} onCancelBooking={cancelBooking} />
            <DayBookingsModal date={dayView.date} bookings={dayView.bookings} loading={dayView.loading} error={dayView.error} onClose={dayView.close} />
        </>
    );
}
