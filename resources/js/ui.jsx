// Shared UI pieces. Colors come only from the tokens in resources/css/app.css
// (bg-bg, bg-surface, text-fg, text-muted, border-line, ...), so both themes just work.

import { Icon } from './icons';

export function Screen({ title, children, footer, className = 'pt-4' }) {
    return (
        <main className={`relative mx-auto flex min-h-[calc(100dvh-5.25rem)] w-full max-w-md flex-col px-5 pb-[calc(2.5rem+var(--tabbar,0px))] ${className}`}>
            {title && (
                <h1 className="mb-6 bg-linear-to-r from-fg to-muted bg-clip-text text-3xl font-bold tracking-tight text-transparent">{title}</h1>
            )}
            <div className="flex-1">{children}</div>
            {footer && <div className="mt-10 text-center text-sm text-muted">{footer}</div>}
        </main>
    );
}

const INPUT =
    'w-full rounded-2xl bg-surface px-4 py-3 text-base text-fg shadow-sm shadow-black/5 ring-1 ring-line outline-none transition placeholder:text-faint focus:ring-2 focus:ring-brand';

export function Field({ label, error, ...props }) {
    return (
        <label className="mb-4 block">
            <span className="mb-1.5 block text-sm text-muted">{label}</span>
            <input {...props} className={INPUT} />
            {error && <span className="mt-1 block text-sm text-danger">{error}</span>}
        </label>
    );
}

export function Select({ label, children, ...props }) {
    return (
        <label className="mb-4 block">
            <span className="mb-1.5 block text-sm text-muted">{label}</span>
            <select {...props} className={INPUT}>
                {children}
            </select>
        </label>
    );
}

export function Button({ variant = 'primary', busy = false, className = '', children, ...props }) {
    const styles = {
        primary: 'bg-accent text-accent-fg hover:opacity-90',
        secondary: 'bg-surface text-fg shadow-sm shadow-black/5 ring-1 ring-line hover:bg-surface-2',
        danger: 'bg-danger text-bg hover:opacity-90',
    };

    return (
        <button
            {...props}
            disabled={busy || props.disabled}
            className={`inline-flex items-center justify-center rounded-full px-6 py-3 font-semibold transition disabled:opacity-50 ${styles[variant]} ${className}`}
        >
            {busy ? 'Please wait…' : children}
        </button>
    );
}

/** Round previous / next button (days, weeks): a clear chevron in a white circle, easy to tap. */
export function ArrowButton({ direction, label, ...props }) {
    return (
        <button
            {...props}
            aria-label={label}
            className="flex size-11 shrink-0 items-center justify-center rounded-full bg-surface text-fg shadow-sm shadow-black/5 ring-1 ring-line transition hover:bg-surface-2 active:scale-95 disabled:pointer-events-none disabled:opacity-35"
        >
            <Icon name={direction === 'left' ? 'chevron-left' : 'chevron-right'} size={20} />
        </button>
    );
}

export function ProgressBar({ value, max, color = 'bg-brand', track = 'bg-surface-2' }) {
    const pct = max > 0 ? Math.min(100, (value / max) * 100) : 0;
    const over = max > 0 && value > max;

    return (
        <div className={`h-2.5 w-full overflow-hidden rounded-full ${track}`}>
            <div className={`h-full rounded-full ${over ? 'bg-warn' : color}`} style={{ width: `${pct}%` }} />
        </div>
    );
}

export function Notice({ tone = 'info', children }) {
    const tones = {
        info: 'border-transparent bg-surface text-fg',
        warn: 'border-warn/40 bg-warn/10 text-warn',
        error: 'border-danger/40 bg-danger/10 text-danger',
    };

    return <div className={`mb-4 rounded-2xl border px-4 py-3 text-sm ${tones[tone]}`}>{children}</div>;
}
