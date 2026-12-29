import type { DateSelectArg } from '@fullcalendar/core';
import type { Variant } from '@/theme';
import type { BookingDiscountType, BookingEvent, BookingSlot, BookingStatus, BookingType } from '@/types/booking';

export function bookingStatusVariant(status: BookingStatus): Variant {
    return {
        confirmed: 'info',
        paid: 'success',
        cancelled: 'neutral',
    }[status] as Variant;
}

/** Local wall-clock value for an <input type="datetime-local">, e.g. "2026-10-06T09:00". */
export function toInputValue(date: Date): string {
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

/**
 * The slot a calendar selection books. A month-view (or any all-day) selection
 * spans the whole day(s) clicked, not an actual time slot — it defaults to a
 * 1-hour slot starting at 9am, which the form's time fields can then change.
 */
export function slotFromSelection(info: DateSelectArg): BookingSlot {
    if (!info.allDay) {
        return { start: toInputValue(info.start), end: toInputValue(info.end) };
    }

    const start = new Date(info.start);
    start.setHours(9, 0, 0, 0);
    const end = new Date(start);
    end.setHours(start.getHours() + 1);

    return { start: toInputValue(start), end: toInputValue(end) };
}

/** The price of the slot before any discount. Mirrors BookingService::priceFor(). */
export function grossPrice(type: BookingType, slot: BookingSlot): number {
    const unitPrice = Number(type.price);

    if (type.rate_type === 'flat') return unitPrice;

    const hours = (new Date(slot.end).getTime() - new Date(slot.start).getTime()) / 3_600_000;

    return Math.round(unitPrice * hours * 100) / 100;
}

/** What the discount comes to in money, capped so it never exceeds the price. */
export function discountAmount(gross: number | null, type: BookingDiscountType, input: string): number {
    const value = Number(input);

    if (gross === null || input === '' || !Number.isFinite(value) || value <= 0) return 0;

    const amount = type === 'percent' ? Math.round(gross * value) / 100 : value;

    return Math.min(Math.round(amount * 100) / 100, gross);
}

export function discountError(gross: number | null, type: BookingDiscountType, input: string): string | undefined {
    if (input === '') return undefined;

    const value = Number(input);

    if (!Number.isFinite(value) || value <= 0) return 'Enter a valid discount.';
    if (type === 'percent' && value > 100) return "A percent discount can't be more than 100.";
    if (type === 'fixed' && gross !== null && value > gross) return `Can't be more than the price (${gross}).`;

    return undefined;
}

/** A row of the calendar feed as a FullCalendar event. */
export function toCalendarEvent(event: BookingEvent) {
    return {
        id: String(event.id),
        title: event.tenant_name ? `${event.tenant_name} · ${event.title}` : event.title,
        start: event.start,
        end: event.end,
        extendedProps: event,
    };
}

/** Bookings keyed by the service that owns them, in the order given. */
export function groupByTenant(bookings: BookingEvent[]): Record<string, BookingEvent[]> {
    return bookings.reduce<Record<string, BookingEvent[]>>((groups, booking) => {
        const tenant = booking.tenant_name ?? 'Unknown service';
        (groups[tenant] ??= []).push(booking);

        return groups;
    }, {});
}
