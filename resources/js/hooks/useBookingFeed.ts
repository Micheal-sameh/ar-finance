import type { EventApi, EventSourceFunc } from '@fullcalendar/core';
import type FullCalendar from '@fullcalendar/react';
import { usePage } from '@inertiajs/react';
import { useCallback, useRef } from 'react';
import api from '@/lib/api';
import type { BookingEvent, BookingSlot } from '@/types/booking';
import { toCalendarEvent } from '@/utils/booking';

/** The calendar's events: loading them from the feed, and reloading them after a change. */
export function useBookingFeed() {
    const calendarRef = useRef<FullCalendar>(null);
    /** Placeholder shown the instant a booking is saved, until the refetch brings the real event in. */
    const pendingEventRef = useRef<EventApi | null>(null);
    const { props: pageProps } = usePage();

    function removePending() {
        pendingEventRef.current?.remove();
        pendingEventRef.current = null;
    }

    // FullCalendar refetches whenever it is handed a different function, so
    // this one only changes when the server sends new page props (a redirect
    // back, a reload, a switch of service) — not on every re-render, which
    // would refetch on each keystroke in the booking form.
    const loadEvents = useCallback<EventSourceFunc>(
        (fetchInfo, successCallback, failureCallback) => {
            api.get<BookingEvent[]>(route('bookings.calendar'), {
                params: { from: fetchInfo.startStr, to: fetchInfo.endStr },
            })
                .then((response) => {
                    const rows = response.data;

                    removePending();

                    if (!Array.isArray(rows)) {
                        failureCallback(new Error('Unexpected response loading the calendar.'));
                        return;
                    }

                    successCallback(rows.map(toCalendarEvent));
                })
                .catch((error) => {
                    removePending();
                    failureCallback(error);
                });
        },
        [pageProps],
    );

    function refetch() {
        calendarRef.current?.getApi().refetchEvents();
    }

    /** Shows a just-saved booking straight away, then reloads to bring in the real one. */
    function addPending(title: string, slot: BookingSlot) {
        pendingEventRef.current?.remove();
        pendingEventRef.current =
            calendarRef.current?.getApi().addEvent({
                title: `${title} · saving…`,
                start: slot.start,
                end: slot.end,
                classNames: ['opacity-75'],
            }) ?? null;

        refetch();
    }

    return { calendarRef, loadEvents, refetch, addPending };
}
