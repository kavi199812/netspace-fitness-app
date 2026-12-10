import { useRef } from 'react';

/**
 * 4-digit PIN entry with auto-advance, backspace navigation, paste support,
 * and instant onComplete(pin) callback as soon as the 4th digit is typed.
 */
export default function PinInput({
    label,
    value = '',
    onChange,
    onComplete,
    disabled = false,
    masked = true,
    autoFocus = false,
    error,
}) {
    const refs = [useRef(null), useRef(null), useRef(null), useRef(null)];
    const digits = Array.from({ length: 4 }, (_, i) => value[i] ?? '');

    function setDigits(nextArr) {
        const joined = nextArr.join('').slice(0, 4);
        onChange(joined);
        if (joined.length === 4) {
            onComplete?.(joined);
        }
    }

    function handleChange(idx, raw) {
        const clean = raw.replace(/\D/g, '');
        if (!clean) {
            const next = [...digits];
            next[idx] = '';
            setDigits(next);
            return;
        }

        // Handle multi-digit paste or fast typing into one box.
        if (clean.length > 1) {
            const next = [...digits];
            for (let i = 0; i < clean.length && idx + i < 4; i++) {
                next[idx + i] = clean[i];
            }
            const focusIdx = Math.min(3, idx + clean.length);
            refs[focusIdx]?.current?.focus();
            setDigits(next);
            return;
        }

        const next = [...digits];
        next[idx] = clean;
        if (idx < 3) refs[idx + 1]?.current?.focus();
        setDigits(next);
    }

    function handleKeyDown(idx, e) {
        if (e.key === 'Backspace' && !digits[idx] && idx > 0) {
            e.preventDefault();
            const next = [...digits];
            next[idx - 1] = '';
            refs[idx - 1]?.current?.focus();
            setDigits(next);
        }
    }

    function handlePaste(e) {
        const pasted = (e.clipboardData.getData('text') || '').replace(/\D/g, '').slice(0, 4);
        if (!pasted) return;
        e.preventDefault();
        const next = Array.from({ length: 4 }, (_, i) => pasted[i] ?? '');
        refs[Math.min(3, pasted.length)]?.current?.focus();
        setDigits(next);
    }

    return (
        <div className="mb-4">
            {label && <span className="mb-2 block text-sm text-muted">{label}</span>}
            <div className="flex items-center justify-center gap-4" onPaste={handlePaste}>
                {digits.map((d, i) => (
                    <input
                        key={i}
                        ref={refs[i]}
                        type={masked ? 'password' : 'text'}
                        inputMode="numeric"
                        pattern="[0-9]*"
                        maxLength={4}
                        autoFocus={autoFocus && i === 0}
                        autoComplete="one-time-code"
                        disabled={disabled}
                        aria-label={`PIN digit ${i + 1}`}
                        value={d}
                        onChange={(e) => handleChange(i, e.target.value)}
                        onKeyDown={(e) => handleKeyDown(i, e)}
                        className="size-14 shrink-0 rounded-full bg-surface text-center text-2xl font-bold text-fg shadow-sm shadow-black/5 ring-1 ring-line outline-none transition focus:ring-2 focus:ring-brand disabled:opacity-50"
                    />
                ))}
            </div>
            {error && <span className="mt-1.5 block text-sm text-danger">{error}</span>}
        </div>
    );
}
