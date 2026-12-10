import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, ApiError } from '../api';
import { addDays, prettyDate, shortDate, todayStr } from '../dates';
import { Button, Field, Notice, Screen } from '../ui';
import { cmToDisplay, displayToCm, displayToKg, formatLength, formatWeight, kgToDisplay, KG_TO_LB, useUnits } from '../units';

const MEASUREMENTS = [
    ['waist_cm', 'Waist', 'W'],
    ['chest_cm', 'Chest', 'C'],
    ['hips_cm', 'Hips', 'H'],
    ['arm_cm', 'Arm', 'A'],
    ['thigh_cm', 'Thigh', 'T'],
];

const FIELDS = ['weight_kg', ...MEASUREMENTS.map(([k]) => k)];

const toForm = (entry, weightUnit, lengthUnit) =>
    Object.fromEntries(
        FIELDS.map((k) => [
            k,
            entry?.[k] == null ? '' : k === 'weight_kg' ? kgToDisplay(entry[k], weightUnit) : cmToDisplay(entry[k], lengthUnit),
        ]),
    );
const dispW = (n, weightUnit) => (Math.round((weightUnit === 'lb' ? n * KG_TO_LB : n) * 10) / 10).toFixed(1);
const signed = (n, weightUnit) => `${n > 0 ? '+' : n < 0 ? '−' : ''}${dispW(Math.abs(n), weightUnit)}`;
const daysBetween = (a, b) => (Date.parse(b) - Date.parse(a)) / 86400000;

/** The newest weight and how it compares with the first and with a week ago. */
function summarize(entries) {
    const weighed = entries.filter((e) => e.weight_kg != null); // newest first
    if (weighed.length === 0) return null;

    const latest = weighed[0];
    const first = weighed[weighed.length - 1];
    const weekAgo = weighed.find((e) => daysBetween(e.measured_on, latest.measured_on) >= 7);

    return {
        latest,
        sinceStart: weighed.length > 1 ? latest.weight_kg - first.weight_kg : null,
        lastWeek: weekAgo ? latest.weight_kg - weekAgo.weight_kg : null,
    };
}

function Stat({ tint, label, value, unit = 'kg' }) {
    return (
        <div className={`rounded-3xl p-4 ${tint}`}>
            <div className="text-xs text-muted">{label}</div>
            <div className="mt-1 text-xl font-bold text-fg">
                {value}
                {value !== '–' && <span className="ml-0.5 text-xs font-medium text-muted">{unit}</span>}
            </div>
        </div>
    );
}

/** Weight over time: a plain SVG line, no chart library. */
function WeightChart({ entries, weightUnit }) {
    const points = entries
        .filter((e) => e.weight_kg != null)
        .slice(0, 60)
        .reverse(); // oldest first

    if (points.length < 2) {
        return <p className="text-sm text-muted">Add your weight on two different days to see your progress line here.</p>;
    }

    const W = 320;
    const H = 130;
    const pad = { l: 8, r: 8, t: 14, b: 8 };
    const values = points.map((p) => p.weight_kg);
    const min = Math.min(...values);
    const max = Math.max(...values);
    const span = Math.max(max - min, 1);
    const total = Math.max(daysBetween(points[0].measured_on, points[points.length - 1].measured_on), 1);

    const x = (p) => pad.l + (daysBetween(points[0].measured_on, p.measured_on) / total) * (W - pad.l - pad.r);
    const y = (p) => pad.t + (1 - (p.weight_kg - min) / span) * (H - pad.t - pad.b);
    const line = points.map((p, i) => `${i === 0 ? 'M' : 'L'}${x(p).toFixed(1)} ${y(p).toFixed(1)}`).join(' ');

    return (
        <div>
            <svg viewBox={`0 0 ${W} ${H}`} className="h-36 w-full" role="img" aria-label={`Weight from ${dispW(values[0], weightUnit)} to ${dispW(values[values.length - 1], weightUnit)} ${weightUnit}`}>
                <path d={line} fill="none" stroke="var(--brand)" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" />
                {points.map((p) => (
                    <circle key={p.id} cx={x(p)} cy={y(p)} r="3.5" fill="var(--surface)" stroke="var(--brand)" strokeWidth="2" />
                ))}
            </svg>
            <div className="mt-1 flex justify-between text-xs text-faint">
                <span>{shortDate(points[0].measured_on)}</span>
                <span>
                    {dispW(min, weightUnit)} – {dispW(max, weightUnit)} {weightUnit}
                </span>
                <span>{shortDate(points[points.length - 1].measured_on)}</span>
            </div>
        </div>
    );
}

export default function BodyPage() {
    const { weightUnit, lengthUnit } = useUnits();
    const [entries, setEntries] = useState(null);
    const [date, setDate] = useState(todayStr());
    const [form, setForm] = useState(() => toForm(null, weightUnit, lengthUnit));
    const [showMore, setShowMore] = useState(false);
    const [error, setError] = useState(null);
    const [saved, setSaved] = useState(false);
    const [busy, setBusy] = useState(false);
    const [shown, setShown] = useState(10);

    const load = useCallback(async () => {
        try {
            const data = await api('/body');
            setEntries(data.entries);
        } catch (e) {
            setError(e instanceof ApiError ? e : new ApiError('Could not load your entries.', 0));
        }
    }, []);

    useEffect(() => {
        load();
    }, [load]);

    // Choosing a day shows what was already saved for it, so editing is just typing over it.
    function pickDate(next) {
        const existing = entries?.find((e) => e.measured_on === next);

        setDate(next);
        setForm(toForm(existing, weightUnit, lengthUnit));
        setShowMore(!!existing && MEASUREMENTS.some(([k]) => existing[k] != null));
        setSaved(false);
        setError(null);
    }

    const set = (key) => (e) => {
        setForm({ ...form, [key]: e.target.value });
        setSaved(false);
    };

    async function submit(e) {
        e.preventDefault();
        setBusy(true);
        setError(null);

        try {
            const payload = {
                measured_on: date,
                weight_kg: displayToKg(form.weight_kg, weightUnit),
                ...Object.fromEntries(MEASUREMENTS.map(([k]) => [k, displayToCm(form[k], lengthUnit)])),
            };
            await api('/body', { method: 'POST', body: payload });
            await load();
            setSaved(true);
        } catch (err) {
            setError(err instanceof ApiError ? err : new ApiError('Something went wrong.', 0));
        } finally {
            setBusy(false);
        }
    }

    async function remove(entry) {
        if (!window.confirm(`Delete the entry for ${prettyDate(entry.measured_on)}?`)) return;

        try {
            await api(`/body/${entry.id}`, { method: 'DELETE' });
            await load();
        } catch (err) {
            setError(err instanceof ApiError ? err : new ApiError('Could not delete it.', 0));
        }
    }

    const fieldError = (name) => error?.errors?.[name]?.[0];
    const summary = entries ? summarize(entries) : null;
    const today = todayStr();
    const hasEntryForDate = entries?.some((e) => e.measured_on === date);

    return (
        <Screen title="Body" footer={<Link to="/" className="underline">← Main menu</Link>}>
            <form onSubmit={submit} className="mb-5 rounded-3xl bg-tint-lilac p-5">
                <div className="mb-4 flex items-center justify-between gap-3">
                    <h2 className="font-semibold text-fg">{hasEntryForDate ? 'Edit entry' : 'Add entry'}</h2>
                    <input
                        type="date"
                        value={date}
                        max={addDays(today, 1)}
                        min={addDays(today, -730)}
                        onChange={(e) => e.target.value && pickDate(e.target.value)}
                        aria-label="Date"
                        className="rounded-full bg-surface px-4 py-2 text-sm font-semibold text-fg ring-1 ring-line outline-none focus:ring-2 focus:ring-brand"
                    />
                </div>

                <Field
                    label={`Weight (${weightUnit})`}
                    inputMode="decimal"
                    placeholder={weightUnit === 'lb' ? 'e.g. 160' : 'e.g. 72.5'}
                    value={form.weight_kg}
                    onChange={set('weight_kg')}
                    error={fieldError('weight_kg')}
                />

                <button type="button" onClick={() => setShowMore(!showMore)} aria-expanded={showMore} className="mb-4 text-sm font-semibold text-fg underline">
                    {showMore ? 'Hide measurements' : `＋ Add measurements (${lengthUnit})`}
                </button>

                {showMore && (
                    <div className="grid grid-cols-2 gap-x-3">
                        {MEASUREMENTS.map(([key, label]) => (
                            <Field key={key} label={`${label} (${lengthUnit})`} inputMode="decimal" value={form[key]} onChange={set(key)} error={fieldError(key)} />
                        ))}
                    </div>
                )}

                {error && Object.keys(error.errors).length === 0 && <Notice tone="error">{error.message}</Notice>}
                {saved && <Notice tone="info">Saved ✓</Notice>}

                <Button type="submit" busy={busy} className="w-full">
                    {hasEntryForDate ? 'Update entry' : 'Save entry'}
                </Button>
            </form>

            {entries === null && !error && <p className="text-muted">Loading…</p>}

            {entries && (
                <>
                    {summary && (
                        <div className="mb-5 grid grid-cols-3 gap-3">
                            <Stat tint="bg-tint-mint" label="Now" value={dispW(summary.latest.weight_kg, weightUnit)} unit={weightUnit} />
                            <Stat tint="bg-tint-peach" label="Last 7 days" value={summary.lastWeek == null ? '–' : signed(summary.lastWeek, weightUnit)} unit={weightUnit} />
                            <Stat tint="bg-tint-lilac" label="Since start" value={summary.sinceStart == null ? '–' : signed(summary.sinceStart, weightUnit)} unit={weightUnit} />
                        </div>
                    )}

                    <section className="mb-5 rounded-3xl bg-surface p-5 shadow-sm shadow-black/5">
                        <h2 className="mb-3 font-semibold text-fg">Weight progress</h2>
                        <WeightChart entries={entries} weightUnit={weightUnit} />
                    </section>

                    <h2 className="mb-3 text-lg font-semibold text-fg">History</h2>
                    {entries.length === 0 && <p className="text-sm text-muted">Nothing yet. Your first entry will show up here.</p>}

                    <ul className="space-y-3">
                        {entries.slice(0, shown).map((e) => (
                            <li key={e.id} className="flex items-center justify-between gap-3 rounded-2xl bg-surface px-4 py-3 shadow-sm shadow-black/5">
                                <button type="button" onClick={() => { pickDate(e.measured_on); window.scrollTo({ top: 0, behavior: 'smooth' }); }} className="min-w-0 flex-1 text-left" aria-label={`Edit ${prettyDate(e.measured_on)}`}>
                                    <div className="flex items-baseline gap-2">
                                        <span className="font-semibold text-fg">{prettyDate(e.measured_on)}</span>
                                        {e.weight_kg != null && <span className="text-fg">{formatWeight(e.weight_kg, weightUnit)}</span>}
                                    </div>
                                    <div className="mt-0.5 text-xs text-muted">
                                        {MEASUREMENTS.filter(([k]) => e[k] != null)
                                            .map(([k, label]) => `${label} ${formatLength(e[k], lengthUnit)}`)
                                            .join(' · ') || 'Weight only'}
                                    </div>
                                </button>
                                <button type="button" aria-label={`Delete ${prettyDate(e.measured_on)}`} className="px-2 text-muted hover:text-danger" onClick={() => remove(e)}>
                                    ✕
                                </button>
                            </li>
                        ))}
                    </ul>

                    {entries.length > shown && (
                        <button type="button" onClick={() => setShown(shown + 20)} className="mt-4 w-full text-center text-sm font-semibold text-fg underline">
                            Show older entries
                        </button>
                    )}
                </>
            )}
        </Screen>
    );
}
