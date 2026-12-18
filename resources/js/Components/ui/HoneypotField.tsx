interface HoneypotFieldProps {
    value: string;
    onChange: (value: string) => void;
}

/**
 * Bot trap: invisible to people (off-screen, skipped by Tab and screen
 * readers) but filled in by bots. The server silently rejects any submit
 * where it has a value.
 */
export default function HoneypotField({ value, onChange }: HoneypotFieldProps) {
    return (
        <div aria-hidden="true" style={{ position: 'absolute', left: '-10000px', width: 1, height: 1, overflow: 'hidden' }}>
            <label htmlFor="website">Leave this field empty</label>
            <input
                id="website"
                type="text"
                name="website"
                tabIndex={-1}
                autoComplete="off"
                value={value}
                onChange={(e) => onChange(e.target.value)}
            />
        </div>
    );
}
