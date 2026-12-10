import { useState } from 'react';
import { api, ApiError } from '../api';
import { useAuth } from '../auth';
import { todayStr } from '../dates';
import PhotoPicker from '../PhotoPicker';
import { Button, Field, Notice, Screen } from '../ui';
import UnitPreferencesCard from '../UnitPreferencesCard';
import { cmToDisplay, cmToFeetInches, displayToCm, displayToKg, feetInchesToCm, kgToDisplay } from '../units';

const SEXES = [
    ['male', 'Male'],
    ['female', 'Female'],
];

const GOALS = [
    ['lose', 'Lose weight'],
    ['muscle', 'Build muscle'],
    ['fit', 'Stay fit'],
];

const ACTIVITIES = [
    ['sedentary', 'Sedentary'],
    ['light', 'Lightly active'],
    ['moderate', 'Moderate'],
    ['very', 'Very active'],
];

const LEVELS = [
    ['beginner', 'Beginner'],
    ['intermediate', 'Intermediate'],
    ['advanced', 'Advanced'],
];

const MEASURES = [
    ['waist_cm', 'Waist'],
    ['chest_cm', 'Chest'],
    ['hips_cm', 'Hips'],
    ['arm_cm', 'Arm'],
    ['thigh_cm', 'Thigh'],
];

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
                        className={`rounded-full px-3.5 py-2 text-sm font-semibold transition ${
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

function ageFromDob(dob) {
    if (!dob) return null;
    const [y, m, d] = dob.split('-').map(Number);
    if (!y || !m || !d) return null;
    const now = new Date();
    let years = now.getFullYear() - y;
    const beforeBirthday = now.getMonth() + 1 < m || (now.getMonth() + 1 === m && now.getDate() < d);
    if (beforeBirthday) years -= 1;

    return years >= 0 && years <= 120 ? years : null;
}

function dobBounds() {
    const now = new Date();
    const pad = (n) => String(n).padStart(2, '0');
    const fmt = (y) => `${y}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;

    return { min: fmt(now.getFullYear() - 100), max: fmt(now.getFullYear() - 13) };
}

/**
 * First-time setup screen shown once after a customer signs up and is approved.
 * Sets units, body metrics, goals, optional measurements, and optional starting progress photos.
 */
export default function OnboardingPage() {
    const { user, setUser, logout } = useAuth();

    const [units, setUnits] = useState({
        weight: user?.units?.weight ?? 'kg',
        height: user?.units?.height ?? 'cm',
        length: user?.units?.length ?? 'cm',
    });
    const [sex, setSex] = useState('');
    const [dob, setDob] = useState('');
    const [heightCm, setHeightCm] = useState('');
    const [heightFt, setHeightFt] = useState('');
    const [heightIn, setHeightIn] = useState('');
    const [weight, setWeight] = useState('');
    const [goal, setGoal] = useState('');
    const [activity, setActivity] = useState('moderate');
    const [level, setLevel] = useState('');
    const [healthNotes, setHealthNotes] = useState('');

    const [showMeasures, setShowMeasures] = useState(false);
    const [measures, setMeasures] = useState({ waist_cm: '', chest_cm: '', hips_cm: '', arm_cm: '', thigh_cm: '' });

    const [showPhotos, setShowPhotos] = useState(false);
    const [photos, setPhotos] = useState([]);

    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);

    const isHeightFt = units.height === 'ft_in';
    const weightUnit = units.weight;
    const lengthUnit = units.length;

    function changeUnit(kind, nextVal) {
        if (units[kind] === nextVal) return;

        if (kind === 'weight') {
            const kg = displayToKg(weight, units.weight);
            if (kg != null) setWeight(kgToDisplay(kg, nextVal));
        } else if (kind === 'height') {
            const cm = isHeightFt ? feetInchesToCm(heightFt, heightIn) : displayToCm(heightCm, 'cm');
            if (cm != null) {
                if (nextVal === 'ft_in') {
                    const { ft, inches } = cmToFeetInches(cm);
                    setHeightFt(ft);
                    setHeightIn(inches);
                } else {
                    setHeightCm(String(cm));
                }
            }
        } else if (kind === 'length') {
            const nextMeasures = {};
            for (const [key] of MEASURES) {
                const cm = displayToCm(measures[key], units.length);
                nextMeasures[key] = cm != null ? cmToDisplay(cm, nextVal) : '';
            }
            setMeasures(nextMeasures);
        }

        setUnits((u) => ({ ...u, [kind]: nextVal }));
    }

    const resolvedHeightCm = isHeightFt ? feetInchesToCm(heightFt, heightIn) : displayToCm(heightCm, 'cm');
    const resolvedWeightKg = displayToKg(weight, weightUnit);
    const computedAge = ageFromDob(dob);
    const bounds = dobBounds();
    const complete = sex && dob && resolvedHeightCm != null && resolvedWeightKg != null && goal && activity && level;

    const fieldError = (key) => error?.errors?.[key]?.[0];

    async function submit(e) {
        e.preventDefault();
        setBusy(true);
        setError(null);

        try {
            const fd = new FormData();
            fd.append('weight_unit', units.weight);
            fd.append('height_unit', units.height);
            fd.append('length_unit', units.length);
            fd.append('sex', sex);
            fd.append('date_of_birth', dob);
            if (resolvedHeightCm != null) fd.append('height_cm', String(resolvedHeightCm));
            if (resolvedWeightKg != null) fd.append('weight_kg', String(resolvedWeightKg));
            fd.append('goal', goal);
            fd.append('activity', activity);
            fd.append('level', level);
            fd.append('measured_on', todayStr());
            if (healthNotes.trim()) fd.append('health_notes', healthNotes.trim());

            for (const [key] of MEASURES) {
                const cm = displayToCm(measures[key], lengthUnit);
                if (cm != null) fd.append(key, String(cm));
            }

            photos.forEach((p, idx) => {
                fd.append(`photos[${idx}]`, p.blob, `start-${idx}.jpg`);
                fd.append(`poses[${idx}]`, p.pose);
            });

            const res = await api('/onboarding', { method: 'POST', body: fd });
            if (res.user) setUser(res.user);
        } catch (err) {
            setError(err instanceof ApiError ? err : new ApiError('Could not save your details. Please try again.', 0));
            setBusy(false);
        }
    }

    return (
        <Screen
            title={`Welcome, ${user.name.split(' ')[0]}`}
            footer={
                <button type="button" className="underline" onClick={logout}>
                    Sign out ({user.email})
                </button>
            }
        >
            <div className="mb-5 rounded-3xl bg-mint p-5 text-mint-fg [--fg:#16241a] [--muted:#41563f]">
                <div className="text-xs font-medium uppercase tracking-wide text-muted">Quick setup</div>
                <h2 className="mt-1 text-xl font-bold text-fg">Let&apos;s personalize your fitness app</h2>
                <p className="mt-1 text-sm text-fg">
                    Enter your details once — we&apos;ll set up your calorie goals, AI coach, supplement guide and progress tracker automatically.
                </p>
            </div>

            <UnitPreferencesCard values={units} onChange={changeUnit} />

            <form onSubmit={submit} noValidate>
                <Choice label="Sex" options={SEXES} value={sex} onChange={setSex} error={fieldError('sex')} />

                <Field
                    label="Date of birth"
                    type="date"
                    min={bounds.min}
                    max={bounds.max}
                    value={dob}
                    onChange={(e) => setDob(e.target.value)}
                    error={fieldError('date_of_birth') || fieldError('age')}
                />
                {computedAge !== null && (
                    <p className="-mt-2.5 mb-4 text-xs font-medium text-muted">Age: {computedAge} years</p>
                )}

                <div className={`grid gap-3 ${isHeightFt ? 'grid-cols-1' : 'grid-cols-2'}`}>
                    <Field
                        label={`Weight (${weightUnit})`}
                        inputMode="decimal"
                        value={weight}
                        onChange={(e) => setWeight(e.target.value)}
                        error={fieldError('weight_kg')}
                        placeholder={weightUnit}
                    />
                    {!isHeightFt && (
                        <Field
                            label="Height (cm)"
                            inputMode="decimal"
                            value={heightCm}
                            onChange={(e) => setHeightCm(e.target.value)}
                            error={fieldError('height_cm')}
                            placeholder="cm"
                        />
                    )}
                </div>

                {isHeightFt && (
                    <div className="grid grid-cols-2 gap-3">
                        <Field label="Height (ft)" inputMode="numeric" value={heightFt} onChange={(e) => setHeightFt(e.target.value)} error={fieldError('height_cm')} placeholder="ft" />
                        <Field label="Height (in)" inputMode="decimal" value={heightIn} onChange={(e) => setHeightIn(e.target.value)} placeholder="in" />
                    </div>
                )}

                <Choice label="Primary goal" options={GOALS} value={goal} onChange={setGoal} error={fieldError('goal')} />
                <Choice label="Daily activity level" options={ACTIVITIES} value={activity} onChange={setActivity} error={fieldError('activity')} />
                <Choice label="Exercise experience" options={LEVELS} value={level} onChange={setLevel} error={fieldError('level')} />

                <div className="mb-4 rounded-3xl bg-surface p-4 shadow-sm shadow-black/5">
                    <button
                        type="button"
                        onClick={() => setShowMeasures((v) => !v)}
                        className="flex w-full items-center justify-between text-left"
                    >
                        <div>
                            <div className="text-sm font-semibold text-fg">Body measurements (optional)</div>
                            <div className="text-xs text-muted">Waist, chest, hips, arm, thigh in {lengthUnit}</div>
                        </div>
                        <span className="rounded-full bg-surface-2 px-3 py-1 text-xs font-semibold text-fg">
                            {showMeasures ? 'Hide' : 'Add'}
                        </span>
                    </button>

                    {showMeasures && (
                        <div className="mt-4 grid grid-cols-2 gap-3">
                            {MEASURES.map(([key, label]) => (
                                <Field
                                    key={key}
                                    label={`${label} (${lengthUnit})`}
                                    inputMode="decimal"
                                    value={measures[key]}
                                    onChange={(e) => setMeasures((m) => ({ ...m, [key]: e.target.value }))}
                                    error={fieldError(key)}
                                    placeholder={lengthUnit}
                                />
                            ))}
                        </div>
                    )}
                </div>

                <div className="mb-4 rounded-3xl bg-surface p-4 shadow-sm shadow-black/5">
                    <button
                        type="button"
                        onClick={() => setShowPhotos((v) => !v)}
                        className="flex w-full items-center justify-between text-left"
                    >
                        <div>
                            <div className="text-sm font-semibold text-fg">Starting progress photos (optional)</div>
                            <div className="text-xs text-muted">Private photos to compare your transformation later</div>
                        </div>
                        <span className="rounded-full bg-surface-2 px-3 py-1 text-xs font-semibold text-fg">
                            {showPhotos ? 'Hide' : 'Add'}
                        </span>
                    </button>

                    {showPhotos && (
                        <div className="mt-4">
                            <PhotoPicker items={photos} onChange={setPhotos} label="Starting photos (up to 3)" />
                        </div>
                    )}
                </div>

                <label className="mb-5 block">
                    <span className="mb-1.5 block text-sm text-muted">Any injuries or health notes? (optional)</span>
                    <textarea
                        rows={2}
                        maxLength={300}
                        value={healthNotes}
                        onChange={(e) => setHealthNotes(e.target.value)}
                        placeholder="e.g. knee pain, lower back injury, asthma"
                        className="w-full rounded-2xl border border-line bg-surface px-4 py-3 text-fg placeholder:text-faint focus:border-brand focus:outline-none"
                    />
                    {fieldError('health_notes') && <p className="mt-1 text-sm text-danger">{fieldError('health_notes')}</p>}
                </label>

                {error && !Object.keys(error.errors || {}).length && <Notice tone="error">{error.message}</Notice>}

                <Button type="submit" busy={busy} disabled={!complete} className="w-full">
                    Save &amp; start
                </Button>
            </form>
        </Screen>
    );
}
