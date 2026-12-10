const ROWS = [
    {
        key: 'weight',
        label: 'Weight',
        hint: 'Body & workouts',
        options: [
            ['kg', 'kg'],
            ['lb', 'lb'],
        ],
    },
    {
        key: 'height',
        label: 'Height',
        hint: null,
        options: [
            ['cm', 'cm'],
            ['ft_in', 'ft / in'],
        ],
    },
    {
        key: 'length',
        label: 'Measurements',
        hint: 'Waist, chest, etc.',
        options: [
            ['cm', 'cm'],
            ['in', 'in'],
        ],
    },
];

/**
 * Compact 3-row independent unit selector: mix and match kg/lb, cm/ft-in, and cm/in freely.
 */
export default function UnitPreferencesCard({ values, onChange, disabled = false }) {
    return (
        <section className="mb-5 rounded-3xl bg-surface p-4 shadow-sm shadow-black/5">
            <div className="mb-3 text-xs font-medium uppercase tracking-wide text-muted">Measurement units</div>
            <div className="space-y-2.5">
                {ROWS.map((row) => (
                    <div key={row.key} className="flex items-center justify-between gap-3">
                        <div className="min-w-0">
                            <div className="text-sm font-semibold text-fg">{row.label}</div>
                            {row.hint && <div className="text-[11px] text-muted">{row.hint}</div>}
                        </div>
                        <div className="flex shrink-0 gap-1 rounded-full bg-surface-2 p-1">
                            {row.options.map(([val, text]) => {
                                const active = values[row.key] === val;

                                return (
                                    <button
                                        key={val}
                                        type="button"
                                        disabled={disabled}
                                        aria-pressed={active}
                                        onClick={() => !active && onChange(row.key, val)}
                                        className={`rounded-full px-3.5 py-1 text-xs font-semibold transition ${
                                            active ? 'bg-accent text-accent-fg shadow-xs' : 'text-muted hover:text-fg'
                                        }`}
                                    >
                                        {text}
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                ))}
            </div>
        </section>
    );
}
