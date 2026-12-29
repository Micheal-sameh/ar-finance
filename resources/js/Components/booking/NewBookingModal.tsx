import { PaymentFields } from '@/Components/booking/PaymentFields';
import { Button } from '@/Components/ui/Button';
import { Input } from '@/Components/ui/Input';
import { Modal } from '@/Components/ui/Modal';
import { Select } from '@/Components/ui/Select';
import type { BookingForm } from '@/hooks/useBookingForm';
import type { BookingDiscountType, BookingRecurrence } from '@/types/booking';

interface Props {
    form: BookingForm;
    /** Name each item's service, for a Platform Admin's combined view. */
    viewingAllTenants: boolean;
}

export function NewBookingModal({ form, viewingAllTenants }: Props) {
    const { slot, selectedItem, gross } = form;

    return (
        <Modal
            open={Boolean(slot)}
            onClose={form.close}
            title="New Booking"
            footer={
                <>
                    <Button variant="outline" onClick={form.close}>
                        Cancel
                    </Button>
                    <Button onClick={form.submit} loading={form.submitting} disabled={!form.canSubmit}>
                        Book
                    </Button>
                </>
            }
        >
            <div className="d-flex flex-column gap-3">
                {form.error && <div style={{ color: 'var(--af-danger)', fontSize: '13px' }}>{form.error}</div>}

                <Select
                    label="What are you booking?"
                    help="The hall, room or resource the customer wants."
                    value={form.bookableItemId ?? ''}
                    onChange={(e) => form.selectItem(e.target.value ? Number(e.target.value) : null)}
                >
                    <option value="">{form.itemsLoading ? 'Loading…' : 'Select an item'}</option>
                    {form.items.map((item) => (
                        <option key={item.id} value={item.id}>
                            {item.name}{viewingAllTenants && item.tenant_name ? ` · ${item.tenant_name}` : ''} {item.is_exclusive ? '' : '(shared)'}
                        </option>
                    ))}
                </Select>

                {form.needsType && selectedItem && (
                    <Select
                        label="Booking type"
                        help="The kind of event. It decides the rate that is charged."
                        value={form.bookingTypeId ?? ''}
                        onChange={(e) => form.setBookingTypeId(e.target.value ? Number(e.target.value) : null)}
                    >
                        <option value="">Select a type</option>
                        {selectedItem.booking_types.map((type) => (
                            <option key={type.id} value={type.id}>
                                {type.name} — {type.price} {type.rate_type === 'hourly' ? '/ hour' : 'flat'}
                            </option>
                        ))}
                    </Select>
                )}

                {slot && (
                    <div className="d-flex gap-3">
                        <Input
                            type="datetime-local"
                            label="Starts"
                            help="When the booking begins."
                            value={slot.start}
                            onChange={(e) => form.setSlot({ ...slot, start: e.target.value })}
                        />
                        <Input
                            type="datetime-local"
                            label="Ends"
                            help="When the booking finishes. It must be after the start."
                            value={slot.end}
                            onChange={(e) => form.setSlot({ ...slot, end: e.target.value })}
                            error={form.endsBeforeStart ? 'Must be after the start time.' : undefined}
                        />
                    </div>
                )}

                <div className="d-flex gap-3">
                    <Select
                        label="Repeat"
                        help="Make the same booking happen again on a regular schedule instead of entering each one by hand."
                        value={form.recurrence}
                        onChange={(e) => form.setRecurrence(e.target.value as BookingRecurrence)}
                    >
                        <option value="none">Does not repeat</option>
                        <option value="daily">Daily</option>
                        <option value="weekly">Weekly</option>
                        <option value="monthly">Monthly</option>
                        <option value="yearly">Yearly</option>
                    </Select>
                    {form.recurrence !== 'none' && (
                        <Input
                            type="date"
                            label="Repeat until"
                            help="The last day the repeating booking can happen. No occurrences are created after it."
                            value={form.recurrenceUntil}
                            min={slot?.start.slice(0, 10)}
                            onChange={(e) => form.setRecurrenceUntil(e.target.value)}
                        />
                    )}
                </div>

                {gross !== null && (
                    <>
                        <div className="d-flex gap-3 align-items-start">
                            <Select
                                label="Discount"
                                help="Optionally reduce the price. Choose Percent to take off a share of it, or Fixed amount to take off a set sum."
                                value={form.discountType}
                                onChange={(e) => form.setDiscountType(e.target.value as BookingDiscountType)}
                            >
                                <option value="percent">Percent (%)</option>
                                <option value="fixed">Fixed amount</option>
                            </Select>
                            <Input
                                type="number"
                                step="0.01"
                                min="0"
                                label="Discount value (optional)"
                                help="How much to take off. For a repeating booking it is applied to every booking in the series."
                                placeholder={form.discountType === 'percent' ? 'e.g. 10' : 'e.g. 50'}
                                value={form.discountValue}
                                onChange={(e) => form.setDiscountValue(e.target.value)}
                                error={form.discountError}
                            />
                        </div>

                        <div style={{ fontSize: '14px' }}>
                            {form.discount > 0 && (
                                <div style={{ color: 'var(--af-label)' }}>
                                    Price {gross} − discount {form.discount}
                                </div>
                            )}
                            Estimated price: <strong>{form.total}</strong>
                        </div>
                    </>
                )}

                <PaymentFields form={form} />

                <Input label="Notes (optional)" help="Anything staff should know about this booking, such as set-up requests." value={form.notes} onChange={(e) => form.setNotes(e.target.value)} />
            </div>
        </Modal>
    );
}
