import { MoneyDisplay } from './MoneyDisplay';

/** "100.00 USD × 50.1" for a journal line on a foreign-currency account. */
export function ForeignAmount({ amount, currency, rate }: { amount: number | string; currency: string; rate: number | string }) {
    return (
        <span style={{ color: 'var(--af-label)', fontSize: '12px', whiteSpace: 'nowrap' }}>
            <MoneyDisplay amount={amount} currency={currency} /> × {Number(rate).toLocaleString(undefined, { maximumFractionDigits: 6 })}
        </span>
    );
}
