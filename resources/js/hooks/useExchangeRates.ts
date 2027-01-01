import { useEffect, useState } from 'react';
import api from '@/lib/api';

/**
 * Central Bank rates for the given currencies on one date, keyed by currency.
 * A currency is missing while loading and null when no rate is available.
 */
export function useExchangeRates(currencies: string[], date: string): Record<string, number | null> {
    const [rates, setRates] = useState<Record<string, number | null>>({});
    const wanted = [...new Set(currencies)].sort().join(',');

    useEffect(() => {
        if (!wanted || !date) return;

        for (const currency of wanted.split(',')) {
            const key = `${currency}|${date}`;

            api.get<{ rate: number | null }>(route('journals.exchange-rate'), { params: { currency, date } })
                .then((response) => setRates((current) => ({ ...current, [key]: response.data.rate })))
                .catch(() => setRates((current) => ({ ...current, [key]: null })));
        }
    }, [wanted, date]);

    return Object.fromEntries(
        wanted
            .split(',')
            .filter((currency) => `${currency}|${date}` in rates)
            .map((currency) => [currency, rates[`${currency}|${date}`]]),
    );
}
