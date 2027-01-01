import { Icon } from '@/Components/layout/Icon';
import { AccountPicker } from './AccountPicker';
import { useAccounts } from '@/hooks/useAccounts';
import type { AccountType, CostCenterType } from '@/types/finance';
import { CostCenterPicker } from './CostCenterPicker';

export interface JournalLineInput {
    account_id: number | null;
    debit: string;
    credit: string;
    cost_center_id: number | null;
    description: string;
    /** null until the user types one; the Central Bank rate is used until then. */
    exchange_rate: string | null;
}

export function emptyJournalLine(): JournalLineInput {
    return { account_id: null, debit: '', credit: '', cost_center_id: null, description: '', exchange_rate: null };
}

const CENTER_TYPE_BY_ACCOUNT_TYPE: Partial<Record<AccountType, CostCenterType>> = { revenue: 'profit', expense: 'cost' };

function hasAmount(line: JournalLineInput): boolean {
    return (parseFloat(line.debit) || 0) > 0 || (parseFloat(line.credit) || 0) > 0;
}

/** The same per-line rounding the server applies. */
export function toBase(amount: number, rate: string): number {
    return Math.round((amount * (parseFloat(rate) || 0) + Number.EPSILON) * 100) / 100;
}

/** A foreign-currency line: the account's currency and the rate in use. */
export interface Conversion {
    currency: string;
    rate: string;
}

export interface JournalLineEditorProps {
    lines: JournalLineInput[];
    onChange: (lines: JournalLineInput[]) => void;
    errors?: Record<string, string>;
    /** Per line: its account currency when that differs from the base currency, and the rate in use. */
    conversions?: (Conversion | null)[];
    baseCurrency?: string;
}

/**
 * The debit/credit line-item grid used by every journal-entry form
 * (manual entries now; invoice/expense/payroll posting previews later).
 * Each line takes two rows so the account name has room to be read.
 */
export function JournalLineEditor({ lines, onChange, errors = {}, conversions = [], baseCurrency = 'EGP' }: JournalLineEditorProps) {
    const { accounts } = useAccounts();
    const requiredCenterType = (accountId: number | null): CostCenterType | null =>
        CENTER_TYPE_BY_ACCOUNT_TYPE[accounts.find((a) => a.id === accountId)?.type as AccountType] ?? null;

    function updateLine(index: number, patch: Partial<JournalLineInput>) {
        onChange(lines.map((line, i) => (i === index ? { ...line, ...patch } : line)));
    }

    return (
        <>
            <div className='journal-head'>
                <span>ACCOUNT</span>
                <span className='text-end'>DEBIT</span>
                <span className='text-end'>CREDIT</span>
                <span />
            </div>

            {lines.map((line, index) => (
                <JournalLineRow
                    key={index}
                    line={line}
                    centerType={requiredCenterType(line.account_id)}
                    conversion={conversions[index] ?? null}
                    baseCurrency={baseCurrency}
                    error={(field) => errors[`lines.${index}.${field}`]}
                    onChange={(patch) => updateLine(index, patch)}
                    onRemove={lines.length > 2 ? () => onChange(lines.filter((_, i) => i !== index)) : undefined}
                />
            ))}

            <button type='button' className='add-line' onClick={() => onChange([...lines, emptyJournalLine()])}>
                <Icon name='plus' size={16} />
                Add another line
            </button>
        </>
    );
}

interface JournalLineRowProps {
    line: JournalLineInput;
    centerType: CostCenterType | null;
    conversion: Conversion | null;
    baseCurrency: string;
    error: (field: string) => string | undefined;
    onChange: (patch: Partial<JournalLineInput>) => void;
    /** Missing when the line cannot be removed. */
    onRemove?: () => void;
}

function JournalLineRow({ line, centerType, conversion, baseCurrency, error, onChange, onRemove }: JournalLineRowProps) {
    // Debit and credit are mutually exclusive: typing in one clears the other.
    function setAmount(side: 'debit' | 'credit', value: string) {
        const other = side === 'debit' ? 'credit' : 'debit';

        onChange({
            [side]: value,
            [other]: value ? '' : line[other],
            cost_center_id: value || line[other] ? line.cost_center_id : null,
        });
    }

    const amountInput = (side: 'debit' | 'credit', label: string) => (
        <input
            type='number'
            step='0.01'
            min='0'
            className={`journal-${side} num`}
            value={line[side]}
            onChange={(e) => setAmount(side, e.target.value)}
            placeholder={conversion ? `${label} (${conversion.currency})` : label}
            aria-label={label}
        />
    );

    return (
        <div className='journal-line'>
            <div className='journal-row'>
                <div className='journal-account'>
                    <AccountPicker
                        value={line.account_id}
                        onChange={(accountId) => onChange({ account_id: accountId, cost_center_id: null, exchange_rate: null })}
                        error={error('account_id')}
                        floating
                    />
                </div>
                {amountInput('debit', 'Debit')}
                {amountInput('credit', 'Credit')}
                <button type='button' className='icon-btn journal-remove' onClick={onRemove} disabled={!onRemove} aria-label='Remove line'>
                    <Icon name='close' size={15} />
                </button>
                <input
                    type='text'
                    className='journal-memo'
                    value={line.description}
                    onChange={(e) => onChange({ description: e.target.value })}
                    placeholder='Line memo (optional)'
                    aria-label='Description'
                />
                <div className='journal-center'>
                    <CostCenterPicker
                        value={line.cost_center_id}
                        filterType={centerType}
                        onChange={(costCenterId) => onChange({ cost_center_id: costCenterId })}
                        error={error('cost_center_id')}
                        disabled={!hasAmount(line)}
                    />
                </div>
            </div>
            {conversion && (
                <ExchangeRateStrip
                    line={line}
                    conversion={conversion}
                    baseCurrency={baseCurrency}
                    error={error('exchange_rate')}
                    onChange={(rate) => onChange({ exchange_rate: rate })}
                />
            )}
        </div>
    );
}

interface ExchangeRateStripProps {
    line: JournalLineInput;
    conversion: Conversion;
    baseCurrency: string;
    error?: string;
    onChange: (rate: string) => void;
}

/** Shown under a line on a foreign-currency account: the rate, and what the amount is worth in the books. */
function ExchangeRateStrip({ line, conversion, baseCurrency, error, onChange }: ExchangeRateStripProps) {
    const amount = (parseFloat(line.debit) || 0) + (parseFloat(line.credit) || 0);

    return (
        <div className='journal-rate'>
            <label>
                <span>1 {conversion.currency} =</span>
                <input type='number' step='any' min='0' value={conversion.rate} onChange={(e) => onChange(e.target.value)} placeholder='Rate' />
                <span>{baseCurrency}</span>
            </label>
            {amount > 0 && parseFloat(conversion.rate) > 0 && (
                <strong>
                    = {toBase(amount, conversion.rate).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} {baseCurrency}
                </strong>
            )}
            {error && <span className='field-error'>{error}</span>}
        </div>
    );
}
