import { forwardRef, useId, type ButtonHTMLAttributes, type ReactNode } from 'react';
import { useWriting } from '@/hooks/useWriting';

export type ButtonVariant = 'primary' | 'outline' | 'danger' | 'ghost';
export type ButtonSize = 'sm' | 'md';

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: ButtonVariant;
    size?: ButtonSize;
    loading?: boolean;
    leadingIcon?: ReactNode;
}

const variantStyles: Record<ButtonVariant, React.CSSProperties> = {
    primary: {
        backgroundColor: 'var(--af-primary)',
        borderColor: 'var(--af-primary)',
        color: '#fff',
        boxShadow: '0 2px 5px rgba(45, 58, 61, 0.2)',
    },
    outline: {
        backgroundColor: 'var(--af-surface)',
        borderColor: 'var(--af-border)',
        color: 'var(--af-text)',
    },
    danger: {
        backgroundColor: 'var(--af-danger)',
        borderColor: 'var(--af-danger)',
        color: '#fff',
    },
    ghost: {
        backgroundColor: 'transparent',
        borderColor: 'transparent',
        color: 'var(--af-label)',
    },
};

const sizeStyles: Record<ButtonSize, React.CSSProperties> = {
    sm: { padding: '5px 12px', fontSize: '13.5px' },
    md: { padding: '0 13px', height: '36px', fontSize: '12.5px' },
};

/** The button pressed last: it is the one that shows progress while its write runs. */
let lastPressed = '';

/**
 * Domain-agnostic button. Colors resolve from theme.ts / CSS variables via
 * `variant`, never hardcoded per call site.
 *
 * Every button is disabled while a write is on its way, so nothing can be
 * submitted twice and no second action started on top of the first.
 */
export const Button = forwardRef<HTMLButtonElement, ButtonProps>(
    ({ variant = 'primary', size = 'md', loading = false, leadingIcon, disabled, className = '', style, children, onClick, ...rest }, ref) => {
        const id = useId();
        const writing = useWriting();
        const busy = loading || (writing && lastPressed === id);
        const blocked = disabled || loading || writing;

        return (
            <button
                ref={ref}
                disabled={blocked}
                onClick={(event) => {
                    lastPressed = id;
                    onClick?.(event);
                }}
                className={`btn d-inline-flex align-items-center gap-2 fw-semibold ${className}`}
                style={{
                    borderRadius: 'var(--af-radius-sm)',
                    border: '1px solid',
                    lineHeight: 1.2,
                    opacity: blocked ? 0.6 : 1,
                    ...variantStyles[variant],
                    ...sizeStyles[size],
                    ...style,
                }}
                {...rest}
            >
                {busy && (
                    <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true" />
                )}
                {!busy && leadingIcon}
                {children}
            </button>
        );
    },
);

Button.displayName = 'Button';
