import { useEffect, useState } from 'react';
import { api, ApiError } from './api';
import { useAuth } from './auth';
import { todayStr } from './dates';
import PhotoPicker from './PhotoPicker';
import { Button, Field, Notice } from './ui';
import { cmToDisplay, displayToCm, displayToKg, formatWeight, formatWeightDelta, kgToDisplay, useUnits } from './units';

const MEASUREMENT_FIELDS = [
    ['waist_cm', 'Waist'],
    ['chest_cm', 'Chest'],
    ['hips_cm', 'Hips'],
    ['arm_cm', 'Arm'],
    ['thigh_cm', 'Thigh'],
];

/**
 * Weekly progress check-in popup modal.
 * Opens automatically every 7 days (or manually from My Profile).
 */
export default function WeeklyCheckinModal({ open, onClose, onSaved }) {
    const { setUser } = useAuth();
    const { weightUnit, lengthUnit } = useUnits();

    const [info, setInfo] = useState(null);
    const [weight, setWeight] = useState('');
    const [showMeasures, setShowMeasures] = useState(false);
    const [showPhotos, setShowPhotos] = useState(false);
    const [measures, setMeasures] = useState({ waist_cm: '', chest_cm: '', hips_cm: '', arm_cm: '', thigh_cm: '' });
    const [photos, setPhotos] = useState([]);
    const [recalc, setRecalc] = useState(true);
    const [busy, setBusy] = useState(false);
    const [skipping, setSkipping] = useState(false);
    const [error, setError] = useState(null);

    useEffect(() => {
        if (!open) return undefined;
        let cancelled = false;

        api('/checkin')
            .then((data) => {
                if (cancelled) return;
                setInfo(data);
                if (data.last_weight_kg != null) {
                    setWeight(kgToDisplay(data.last_weight_kg, weightUnit));
                }
            })
            .catch(() => {});

        return () => {
            cancelled = true;
        };
    }, [open, weightUnit]);

    if (!open) return null;

    const typedKg = displayToKg(weight, weightUnit);
    const deltaKg = typedKg != null && info?.last_weight_kg != null ? typedKg - info.last_weight_kg : null;

    async function submit(e) {
        e.preventDefault();
        setBusy(true);
        setError(null);

        try {
            const fd = new FormData();
            fd.append('action', 'update');
            fd.append('measured_on', todayStr());
            if (typedKg != null) fd.append('weight_kg', String(typedKg));
            fd.append('recalculate_goals', recalc ? '1' : '0');

            for (const [key] of MEASUREMENT_FIELDS) {
                const cm = displayToCm(measures[key], lengthUnit);
                if (cm != null) fd.append(key, String(cm));
            }

            photos.forEach((p, idx) => {
                fd.append(`photos[${idx}]`, p.blob, `progress-${idx}.jpg`);
                fd.append(`poses[${idx}]`, p.pose);
            });

            const res = await api('/checkin', { method: 'POST', body: fd });
            if (res.user) setUser(res.user);
            onSaved?.(res);
            onClose();
        } catch (err) {
            setError(err instanceof ApiError ? err : new ApiError('Could not save your check-in. Please try again.', 0));
        } finally {
            setBusy(false);
        }
    }

    async function noChange() {
        setSkipping(true);
        setError(null);

        try {
            const res = await api('/checkin', { method: 'POST', body: { action: 'no_change' } });
            if (res.user) setUser(res.user);
            onClose();
        } catch (err) {
            setError(err instanceof ApiError ? err : new ApiError('Could not update check-in status.', 0));
        } finally {
            setSkipping(false);
        }
    }

    return (
        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="weekly-checkin-title"
            className="fixed inset-0 z-50 flex items-end justify-center bg-black/55 p-4 backdrop-blur-xs sm:items-center"
        >
            <div className="max-h-[90dvh] w-full max-w-md overflow-y-auto rounded-3xl bg-bg p-5 shadow-2xl">
                <div className="mb-4 flex items-start justify-between gap-3">
                    <div>
                        <span className="inline-block rounded-full bg-mint px-3 py-0.5 text-xs font-semibold text-mint-fg">
                            Weekly check-in
                        </span>
                        <h2 id="weekly-checkin-title" className="mt-2 text-xl font-bold text-fg">
                            How&apos;s your progress?
                        </h2>
                        {info?.last_weight_kg != null && (
                            <p className="mt-0.5 text-xs text-muted">
                                Last logged: {formatWeight(info.last_weight_kg, weightUnit)}
                                {info.days_since > 0 ? ` · ${info.days_since} day${info.days_since === 1 ? '' : 's'} ago` : ''}
                            </p>
                        )}
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="Close for now"
                        className="flex size-9 shrink-0 items-center justify-center rounded-full bg-surface-2 text-lg font-semibold text-fg hover:bg-line"
                    >
                        ×
                    </button>
                </div>

                <form onSubmit={submit} noValidate>
                    <Field
                        label={`Current weight (${weightUnit})`}
                        inputMode="decimal"
                        value={weight}
                        onChange={(e) => setWeight(e.target.value)}
                        placeholder={weightUnit}
                        error={error?.errors?.weight_kg?.[0]}
                    />

                    {deltaKg !== null && Math.abs(deltaKg) >= 0.05 && (
                        <p className="-mt-2 mb-4 text-xs font-semibold text-brand">
                            {formatWeightDelta(deltaKg, weightUnit)} since your last check-in
                        </p>
                    )}

                    <div className="mb-3 flex flex-wrap gap-2">
                        <button
                            type="button"
                            onClick={() => setShowMeasures((v) => !v)}
                            className="rounded-full bg-surface px-3.5 py-2 text-xs font-semibold text-fg ring-1 ring-line hover:bg-surface-2"
                        >
                            {showMeasures ? '− Hide measurements' : '+ Update measurements (optional)'}
                        </button>
                        <button
                            type="button"
                            onClick={() => setShowPhotos((v) => !v)}
                            className="rounded-full bg-surface px-3.5 py-2 text-xs font-semibold text-fg ring-1 ring-line hover:bg-surface-2"
                        >
                            {showPhotos ? '− Hide photos' : '+ Add progress photos'}
                        </button>
                    </div>

                    {showMeasures && (
                        <div className="mb-4 grid grid-cols-2 gap-3 rounded-2xl bg-surface p-4 shadow-sm shadow-black/5">
                            {MEASUREMENT_FIELDS.map(([key, label]) => (
                                <Field
                                    key={key}
                                    label={`${label} (${lengthUnit})`}
                                    inputMode="decimal"
                                    value={measures[key]}
                                    onChange={(e) => setMeasures((m) => ({ ...m, [key]: e.target.value }))}
                                    placeholder={
                                        info?.last_measurements?.[key] != null
                                            ? `Last: ${cmToDisplay(info.last_measurements[key], lengthUnit)}`
                                            : lengthUnit
                                    }
                                />
                            ))}
                        </div>
                    )}

                    {showPhotos && (
                        <div className="mb-4 rounded-2xl bg-surface p-4 shadow-sm shadow-black/5">
                            <PhotoPicker items={photos} onChange={setPhotos} />
                        </div>
                    )}

                    {info?.has_nutrition_profile && (
                        <label className="mb-4 flex items-center gap-2.5 text-sm text-fg">
                            <input
                                type="checkbox"
                                checked={recalc}
                                onChange={(e) => setRecalc(e.target.checked)}
                                className="size-4 accent-brand"
                            />
                            <span>Update my daily calorie &amp; macro targets</span>
                        </label>
                    )}

                    {error && !Object.keys(error.errors || {}).length && (
                        <Notice tone="error">{error.message}</Notice>
                    )}

                    <div className="space-y-2.5">
                        <Button type="submit" busy={busy} disabled={typedKg == null} className="w-full">
                            Save progress
                        </Button>
                        <Button type="button" variant="secondary" busy={skipping} onClick={noChange} className="w-full">
                            No change this week
                        </Button>
                    </div>
                </form>
            </div>
        </div>
    );
}
