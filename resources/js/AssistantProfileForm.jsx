import { useState } from 'react';
import { api, ApiError } from './api';
import { Button, Field, Notice } from './ui';
import { cmToFeetInches, displayToCm, displayToKg, feetInchesToCm, kgToDisplay, useUnits } from './units';

const SEXES = [
    ['male', 'Male'],
    ['female', 'Female'],
];

const GOALS = [
    ['lose', 'Lose weight'],
    ['muscle', 'Build muscle'],
    ['fit', 'Stay fit'],
];

const LEVELS = [
    ['beginner', 'Beginner'],
    ['intermediate', 'Intermediate'],
    ['advanced', 'Advanced'],
];

/** One row of choice pills (a radio group that is easy to tap). */
function Choice({ label, options, value, onChange, error }) {
    return (
        <fieldset className="mb-4">
            <legend className="mb-1.5 text-sm text-muted">{label}</legend>
            <div className="flex flex-wrap gap-2">
                {options.map(([key, text]) => (
                    <button
                        key={key}
                        type="button"
                        aria-pressed={value === key}
                        onClick={() => onChange(key)}
                        className={`rounded-full px-4 py-2.5 text-sm font-semibold transition ${
                            value === key ? 'bg-accent text-accent-fg' : 'bg-surface text-fg ring-1 ring-line hover:bg-surface-2'
                        }`}
                    >
                        {text}
                    </button>
                ))}
            </div>
            {error && <p className="mt-1 text-sm text-danger">{error}</p>}
        </fieldset>
    );
}

const text = (v) => (v == null ? '' : String(v));

/**
 * The questions the assistant asks before the first chat (sex, age, height, weight, goal...).
 * `initial` is the saved profile when editing, or what the app already knows the first time.
 */
export default function AssistantProfileForm({ initial, editing, onSaved, onCancel }) {
    const { weightUnit, isHeightFt } = useUnits();
    const initFtIn = cmToFeetInches(initial?.height_cm);
    const [form, setForm] = useState({
        sex: initial?.sex ?? '',
        age: text(initial?.age),
        height_cm: text(initial?.height_cm),
        height_ft: initFtIn.ft,
        height_in: initFtIn.inches,
        weight: kgToDisplay(initial?.weight_kg, weightUnit),
        goal: initial?.goal ?? '',
        level: initial?.level ?? '',
        health_notes: initial?.health_notes ?? '',
    });
    const [consent, setConsent] = useState(!!editing);
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(false);

    const set = (key) => (value) => setForm((f) => ({ ...f, [key]: value }));
    const typed = (key) => (e) => set(key)(e.target.value);
    const fieldError = (key) => error?.errors?.[key]?.[0];
    const num = (v) => (v.trim() === '' ? null : Number(v.replace(',', '.')));

    const resolvedHeightCm = isHeightFt ? feetInchesToCm(form.height_ft, form.height_in) : displayToCm(form.height_cm, 'cm');
    const resolvedWeightKg = displayToKg(form.weight, weightUnit);
    const complete = form.sex && form.age && resolvedHeightCm != null && resolvedWeightKg != null && form.goal && form.level && consent;

    async function submit(e) {
        e.preventDefault();
        setBusy(true);
        setError(null);

        try {
            const data = await api('/assistant/profile', {
                method: 'PUT',
                body: {
                    sex: form.sex,
                    age: num(form.age),
                    height_cm: resolvedHeightCm,
                    weight_kg: resolvedWeightKg,
                    goal: form.goal,
                    level: form.level,
                    health_notes: form.health_notes.trim() || null,
                    consent,
                },
            });
            onSaved(data.profile);
        } catch (err) {
            setError(err instanceof ApiError ? err : new ApiError('Something went wrong. Please try again.', 0));
            setBusy(false);
        }
    }

    return (
        <form onSubmit={submit} noValidate>
            <div className="mb-5 rounded-3xl bg-tint-lilac p-5">
                <h2 className="text-lg font-semibold text-fg">{editing ? 'Your details' : 'First, tell me about you'}</h2>
                <p className="mt-1 text-sm text-muted">
                    {editing ? 'Keep these up to date so the advice keeps fitting you.' : 'A few quick questions so my advice fits you. You can change them any time.'}
                </p>
            </div>

            <Choice label="Are you male or female?" options={SEXES} value={form.sex} onChange={set('sex')} error={fieldError('sex')} />

            <div className={`grid gap-3 ${isHeightFt ? 'grid-cols-2' : 'grid-cols-3'}`}>
                <Field label="Age" inputMode="numeric" value={form.age} onChange={typed('age')} error={fieldError('age')} placeholder="years" />
                {!isHeightFt && <Field label="Height (cm)" inputMode="decimal" value={form.height_cm} onChange={typed('height_cm')} error={fieldError('height_cm')} placeholder="cm" />}
                <Field label={`Weight (${weightUnit})`} inputMode="decimal" value={form.weight} onChange={typed('weight')} error={fieldError('weight_kg')} placeholder={weightUnit} />
            </div>
            {isHeightFt && (
                <div className="grid grid-cols-2 gap-3">
                    <Field label="Height (ft)" inputMode="numeric" value={form.height_ft} onChange={typed('height_ft')} error={fieldError('height_cm')} placeholder="ft" />
                    <Field label="Height (in)" inputMode="decimal" value={form.height_in} onChange={typed('height_in')} placeholder="in" />
                </div>
            )}

            <Choice label="What is your goal?" options={GOALS} value={form.goal} onChange={set('goal')} error={fieldError('goal')} />
            <Choice label="Exercise experience" options={LEVELS} value={form.level} onChange={set('level')} error={fieldError('level')} />

            <label className="mb-4 block">
                <span className="mb-1.5 block text-sm text-muted">Any injuries or health conditions? (optional)</span>
                <textarea
                    rows={2}
                    maxLength={300}
                    value={form.health_notes}
                    onChange={typed('health_notes')}
                    placeholder="e.g. knee pain, diabetes. Leave empty if none."
                    className="w-full rounded-2xl bg-surface px-4 py-3 text-base text-fg shadow-sm shadow-black/5 ring-1 ring-line outline-none placeholder:text-faint focus:ring-2 focus:ring-brand"
                />
            </label>

            <label className="mb-4 flex items-start gap-3">
                <input type="checkbox" checked={consent} onChange={(e) => setConsent(e.target.checked)} className="mt-0.5 size-5 shrink-0 accent-[var(--brand)]" />
                <span className="text-sm text-muted">
                    I agree that these details are saved and sent to the AI service, only to personalise the assistant&apos;s answers.
                </span>
            </label>
            {fieldError('consent') && <p className="-mt-2 mb-4 text-sm text-danger">{fieldError('consent')}</p>}

            {error && Object.keys(error.errors).length === 0 && <Notice tone="error">{error.message}</Notice>}

            <Button type="submit" busy={busy} disabled={!complete} className="w-full">
                {editing ? 'Save details' : 'Start chatting'}
            </Button>
            {editing && (
                <Button type="button" variant="secondary" onClick={onCancel} className="mt-3 w-full">
                    Cancel
                </Button>
            )}
        </form>
    );
}
