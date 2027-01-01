import { Listbox, ListboxButton, ListboxOption, ListboxOptions } from '@headlessui/react';
import { Check, ChevronDown } from 'lucide-react';
import { Children, type CSSProperties, Fragment, isValidElement, type ReactNode } from 'react';
import { InfoTip } from '@/Components/ui/InfoTip';

export interface SelectProps {
    label?: string;
    error?: string;
    help?: string;
    id?: string;
    name?: string;
    value?: string | number;
    /** Called like a native select's change event, so `e.target.value` holds the choice. */
    onChange?: (event: { target: { value: string } }) => void;
    disabled?: boolean;
    className?: string;
    style?: CSSProperties;
    'aria-label'?: string;
    /** `<option>` and `<optgroup>` elements. Custom components that render them are not read. */
    children?: ReactNode;
}

type Item = { group: string } | { value: string; label: ReactNode; disabled: boolean; grouped: boolean };

function readItems(children: ReactNode, grouped = false): Item[] {
    return Children.toArray(children).flatMap((child): Item[] => {
        if (!isValidElement<{ value?: string | number; label?: string; disabled?: boolean; children?: ReactNode }>(child)) {
            return [];
        }

        const { value, label, disabled = false, children: content } = child.props;

        if (child.type === Fragment) return readItems(content, grouped);
        if (child.type === 'optgroup') return [{ group: label ?? '' }, ...readItems(content, true)];

        return [{ value: String(value ?? content ?? ''), label: content, disabled, grouped }];
    });
}

/**
 * The app's dropdown: written like a native `<select>`, but the list is drawn
 * by us so it matches the rest of the app instead of the browser or phone.
 */
export function Select({ label, error, help, id, name, value, onChange, disabled, className = '', style, children, 'aria-label': ariaLabel }: SelectProps) {
    const selectId = id ?? name;
    const items = readItems(children);
    const options = items.filter((item) => 'value' in item);
    const selected = options.find((option) => option.value === String(value ?? '')) ?? options[0];

    return (
        <div style={{ minWidth: 0, maxWidth: style?.maxWidth }}>
            {label && (
                <label htmlFor={selectId} className="d-block" style={{ fontSize: '12px', fontWeight: 600, color: '#5e6b80', marginBottom: '6px' }}>
                    {label}
                    {help && (
                        <span className="ms-1 d-inline-block mb-0">
                            <InfoTip label={`About ${label}`}>{help}</InfoTip>
                        </span>
                    )}
                </label>
            )}
            <Listbox name={name} value={selected?.value ?? ''} onChange={(next: string) => onChange?.({ target: { value: next } })} disabled={disabled}>
                <ListboxButton
                    id={selectId}
                    aria-label={ariaLabel}
                    className={`fg-control d-flex align-items-center justify-content-between gap-2 text-start ${className}`}
                    style={{
                        width: '100%',
                        minWidth: '140px',
                        border: `1px solid ${error ? 'var(--af-danger)' : 'var(--af-border)'}`,
                        borderRadius: 'var(--af-radius-sm)',
                        backgroundColor: 'var(--af-surface)',
                        fontSize: '13px',
                        opacity: disabled ? 0.6 : 1,
                        ...style,
                    }}
                >
                    <span className="text-truncate" dir="auto">
                        {selected?.label}
                    </span>
                    <ChevronDown size={16} className="flex-shrink-0" style={{ color: 'var(--af-label)' }} />
                </ListboxButton>

                <ListboxOptions
                    anchor={{ to: 'bottom start', gap: 4, padding: 8 }}
                    className="py-1"
                    // The list is portalled, but React still bubbles its clicks to a clickable table row.
                    onClick={(event) => event.stopPropagation()}
                    style={{
                        zIndex: 2000,
                        outline: 'none',
                        width: 'var(--button-width)',
                        minWidth: '200px',
                        maxHeight: '280px',
                        overflowY: 'auto',
                        backgroundColor: 'var(--af-surface)',
                        border: '1px solid var(--af-border)',
                        borderRadius: 'var(--af-radius-sm)',
                        boxShadow: '0 10px 15px -3px rgb(15 23 42 / 0.1)',
                    }}
                >
                    {items.map((item, index) =>
                        'group' in item ? (
                            <div
                                key={`group-${index}`}
                                className="px-3 pt-2 pb-1"
                                style={{ fontSize: '11px', fontWeight: 600, textTransform: 'uppercase', letterSpacing: '0.04em', color: 'var(--af-label)' }}
                            >
                                {item.group}
                            </div>
                        ) : (
                            <ListboxOption key={`${item.value}-${index}`} value={item.value} disabled={item.disabled} as="div">
                                {({ focus, selected: isSelected }) => (
                                    <div
                                        className="d-flex align-items-center justify-content-between gap-2 px-3 py-2"
                                        style={{
                                            fontSize: '13px',
                                            cursor: item.disabled ? 'default' : 'pointer',
                                            color: item.disabled ? 'var(--af-label)' : undefined,
                                            backgroundColor: focus ? '#EFF4FE' : 'transparent',
                                        }}
                                    >
                                        <span dir="auto">{item.label}</span>
                                        {isSelected && <Check size={14} className="flex-shrink-0" color="var(--af-primary)" />}
                                    </div>
                                )}
                            </ListboxOption>
                        ),
                    )}
                </ListboxOptions>
            </Listbox>
            {error ? (
                <div style={{ color: 'var(--af-danger)', fontSize: '12px', marginTop: '4px' }}>{error}</div>
            ) : help && !label ? (
                <div style={{ color: 'var(--af-label)', fontSize: '12px', marginTop: '4px' }}>{help}</div>
            ) : null}
        </div>
    );
}
