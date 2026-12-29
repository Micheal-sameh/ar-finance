import { Banknote, CreditCard, Landmark, Smartphone } from 'lucide-react';
import { Button } from '@/Components/ui/Button';
import { InfoTip } from '@/Components/ui/InfoTip';
import { Input } from '@/Components/ui/Input';
import { Select } from '@/Components/ui/Select';
import type { BookingForm } from '@/hooks/useBookingForm';
import type { BookingPaymentMethod } from '@/types/booking';

const PAYMENT_METHODS: { value: BookingPaymentMethod; label: string; Icon: typeof Banknote; referenceLabel: string; referenceHelp: string }[] = [
    {
        value: 'cash',
        label: 'Cash',
        Icon: Banknote,
        referenceLabel: 'Cash receipt number (optional)',
        referenceHelp: 'The number on the cash receipt or voucher given to the customer. It is saved on the booking and its journal entry so the payment can be matched later.',
    },
    {
        value: 'bank_transfer',
        label: 'Bank transfer',
        Icon: Landmark,
        referenceLabel: 'Bank transfer reference (optional)',
        referenceHelp: 'The reference number of the bank transfer, as shown on the transfer receipt or bank statement. It is saved on the booking and its journal entry so the payment can be matched later.',
    },
    {
        value: 'pos',
        label: 'POS',
        Icon: CreditCard,
        referenceLabel: 'POS transaction reference (optional)',
        referenceHelp: 'The transaction or receipt number printed on the POS slip. It is saved on the booking and its journal entry so the payment can be matched later.',
    },
    {
        value: 'instapay',
        label: 'InstaPay',
        Icon: Smartphone,
        referenceLabel: 'InstaPay reference number (optional)',
        referenceHelp: 'The reference number of the InstaPay transfer, as shown on the confirmation in the InstaPay app. It is saved on the booking and its journal entry so the payment can be matched later.',
    },
];

/** How the booking is paid: method, receiving account and reference. */
export function PaymentFields({ form }: { form: BookingForm }) {
    const selected = PAYMENT_METHODS.find((method) => method.value === form.paymentMethod)!;

    return (
        <>
            <div>
                <div className="d-block" style={{ fontSize: '12px', fontWeight: 600, color: '#5e6b80', marginBottom: '6px' }}>
                    Payment method
                    <span className="ms-1">
                        <InfoTip label="About Payment method">
                            How the customer pays. The money is recorded in the account your finance team set for this method (cash, bank or POS).
                        </InfoTip>
                    </span>
                </div>
                <div className="d-flex gap-2 flex-wrap">
                    {PAYMENT_METHODS.map(({ value, label, Icon }) => (
                        <Button
                            key={value}
                            type="button"
                            variant={form.paymentMethod === value ? 'primary' : 'outline'}
                            leadingIcon={<Icon size={16} />}
                            aria-pressed={form.paymentMethod === value}
                            onClick={() => form.selectPaymentMethod(value)}
                            style={{ flex: 1 }}
                        >
                            {label}
                        </Button>
                    ))}
                </div>
            </div>

            {form.accounts.length > 1 && (
                <Select
                    label="Paid into account"
                    help="Which of your accounts received this payment. The first one is the default; pick another when the customer paid into a different bank account."
                    value={form.paymentAccountId ?? form.accounts[0].id}
                    onChange={(e) => form.setPaymentAccountId(Number(e.target.value))}
                >
                    {form.accounts.map((account) => (
                        <option key={account.id} value={account.id}>
                            {account.label}
                        </option>
                    ))}
                </Select>
            )}

            <Input
                label={selected.referenceLabel}
                help={selected.referenceHelp}
                maxLength={100}
                value={form.paymentReference}
                onChange={(e) => form.setPaymentReference(e.target.value)}
            />
        </>
    );
}
