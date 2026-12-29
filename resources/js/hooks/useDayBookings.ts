import { useState } from 'react';
import api from '@/lib/api';
import type { BookingEvent } from '@/types/booking';
import { toInputValue } from '@/utils/booking';

const LOAD_ERROR = 'Could not load the bookings for that day. Close this and try again.';

/** One day's bookings across every service, for the Platform Admin's day view. */
export function useDayBookings() {
    const [date, setDate] = useState<string | null>(null);
    const [bookings, setBookings] = useState<BookingEvent[]>([]);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);

    function open(dateStr: string) {
        const day = dateStr.slice(0, 10);
        const from = `${day}T00:00:00`;
        const to = new Date(from);
        to.setDate(to.getDate() + 1);

        setDate(day);
        setBookings([]);
        setLoading(true);
        setError(null);

        api.get<BookingEvent[]>(route('bookings.calendar'), { params: { from, to: toInputValue(to) } })
            .then((response) => {
                if (!Array.isArray(response.data)) {
                    setError(LOAD_ERROR);
                    return;
                }

                setBookings(response.data);
            })
            .catch(() => setError(LOAD_ERROR))
            .finally(() => setLoading(false));
    }

    function close() {
        setDate(null);
        setBookings([]);
    }

    return { date, bookings, loading, error, open, close };
}
