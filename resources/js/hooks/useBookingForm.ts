import type { DateSelectArg } from '@fullcalendar/core';
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { useBookableItems } from '@/hooks/useBookableItems';
import type { BookingDiscountType, BookingPaymentMethod, BookingRecurrence, BookingSlot, PaymentAccountOptions } from '@/types/booking';
import * as pricing from '@/utils/booking';

interface Options {
    paymentAccounts: PaymentAccountOptions;
    /** Called once the server has accepted the booking. */
    onBooked: (title: string, slot: BookingSlot) => void;
}

/** State, pricing and submission of the "New Booking" form. */
export function useBookingForm({ paymentAccounts, onBooked }: Options) {
    const { items, loading: itemsLoading } = useBookableItems();

    const [slot, setSlot] = useState<BookingSlot | null>(null);
    const [bookableItemId, setBookableItemId] = useState<number | null>(null);
    const [bookingTypeId, setBookingTypeId] = useState<number | null>(null);
    const [recurrence, setRecurrence] = useState<BookingRecurrence>('none');
    const [recurrenceUntil, setRecurrenceUntil] = useState('');
    const [notes, setNotes] = useState('');
    const [paymentMethod, setPaymentMethod] = useState<BookingPaymentMethod>('cash');
    const [paymentAccountId, setPaymentAccountId] = useState<number | null>(null);
    const [paymentReference, setPaymentReference] = useState('');
    const [discountType, setDiscountType] = useState<BookingDiscountType>('percent');
    const [discountValue, setDiscountValue] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [submitting, setSubmitting] = useState(false);

    const selectedItem = items.find((item) => item.id === bookableItemId) ?? null;
    const selectedType = selectedItem?.booking_types.find((type) => type.id === bookingTypeId) ?? null;
    const needsType = Boolean(selectedItem && selectedItem.booking_types.length > 0);
    const accounts = paymentAccounts[paymentMethod] ?? [];

    const gross = selectedItem && selectedType && slot ? pricing.grossPrice(selectedType, slot) : null;
    const discount = pricing.discountAmount(gross, discountType, discountValue);
    const discountError = pricing.discountError(gross, discountType, discountValue);
    /** The price after the discount — what the customer actually owes. */
    const total = gross === null ? null : Math.round((gross - discount) * 100) / 100;

    const endsBeforeStart = slot !== null && slot.end <= slot.start;
    const isIncomplete = !slot || !bookableItemId || (needsType && !bookingTypeId) || (recurrence !== 'none' && !recurrenceUntil);
    const canSubmit = !isIncomplete && !endsBeforeStart && !discountError;

    /** Starts a fresh form for the slot picked on the calendar. */
    function open(info: DateSelectArg) {
        setBookableItemId(null);
        setBookingTypeId(null);
        setRecurrence('none');
        setRecurrenceUntil('');
        setNotes('');
        setDiscountType('percent');
        setDiscountValue('');
        setPaymentMethod('cash');
        setPaymentAccountId(null);
        setPaymentReference('');
        setError(null);
        setSlot(pricing.slotFromSelection(info));
    }

    function close() {
        setSlot(null);
    }

    function selectItem(id: number | null) {
        setBookableItemId(id);
        setBookingTypeId(null);
    }

    function selectPaymentMethod(method: BookingPaymentMethod) {
        setPaymentMethod(method);
        setPaymentAccountId(null);
    }

    function submit() {
        if (isIncomplete || discountError) return;

        setSubmitting(true);
        setError(null);

        router.post(
            route('bookings.store'),
            {
                bookable_item_id: bookableItemId,
                booking_type_id: needsType ? bookingTypeId : null,
                recurrence,
                recurrence_until: recurrence === 'none' ? null : recurrenceUntil,
                starts_at: slot.start,
                ends_at: slot.end,
                notes: notes || null,
                payment_method: paymentMethod,
                payment_reference: paymentReference.trim() || null,
                payment_account_id: accounts.length > 1 ? paymentAccountId : null,
                discount_type: discountValue === '' ? null : discountType,
                discount_value: discountValue === '' ? null : Number(discountValue),
            },
            {
                // Without this, Inertia fully remounts the page on this
                // POST's redirect-back response — tearing down the live
                // FullCalendar instance (and this form's state) before
                // onBooked can refetch against it.
                preserveState: true,
                preserveScroll: true,
                onSuccess: (page) => {
                    const flashError = (page.props.flash as { error?: string } | undefined)?.error;

                    if (flashError) {
                        setError(flashError);
                        return;
                    }

                    close();
                    onBooked(selectedItem?.name ?? 'Booking', slot);
                },
                onFinish: () => setSubmitting(false),
            },
        );
    }

    return {
        items,
        itemsLoading,
        slot,
        setSlot,
        bookableItemId,
        selectItem,
        selectedItem,
        needsType,
        bookingTypeId,
        setBookingTypeId,
        recurrence,
        setRecurrence,
        recurrenceUntil,
        setRecurrenceUntil,
        notes,
        setNotes,
        paymentMethod,
        selectPaymentMethod,
        accounts,
        paymentAccountId,
        setPaymentAccountId,
        paymentReference,
        setPaymentReference,
        discountType,
        setDiscountType,
        discountValue,
        setDiscountValue,
        discount,
        discountError,
        gross,
        total,
        endsBeforeStart,
        canSubmit,
        error,
        submitting,
        open,
        close,
        submit,
    };
}

export type BookingForm = ReturnType<typeof useBookingForm>;
