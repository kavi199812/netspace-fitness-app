import { useEffect, useState } from 'react';
import { api, ApiError } from './api';
import ExerciseInfoButton from './ExerciseInfo';
import { Button, Field, Notice, Select } from './ui';
import { EQUIPMENT, label, MUSCLES, TRACKING } from './workouts';

const CHIP = 'rounded-full border px-3 py-1 text-sm transition';

/** Search the library, or create your own exercise, then hand the chosen exercise to onPick. */
export default function ExercisePicker({ onPick, onClose }) {
    const [list, setList] = useState(null);
    const [q, setQ] = useState('');
    const [muscle, setMuscle] = useState('');
    const [error, setError] = useState(null);
    const [creating, setCreating] = useState(false);
    const [form, setForm] = useState({ name: '', muscle_group: 'chest', equipment: 'dumbbell', tracking: 'weight_reps', video_url: '', how_to: '' });
    const [fieldErrors, setFieldErrors] = useState({});
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        api('/exercises')
            .then((r) => setList(r.exercises))
            .catch((e) => setError(e.message || 'Could not load exercises.'));
    }, []);

    const needle = q.trim().toLowerCase();
    const shown = (list ?? []).filter((e) => (!muscle || e.muscle_group === muscle) && e.name.toLowerCase().includes(needle));

    async function create(e) {
        e.preventDefault();
        setBusy(true);
        setFieldErrors({});

        try {
            const res = await api('/exercises', { method: 'POST', body: { ...form, video_url: form.video_url.trim() || null, how_to: form.how_to.trim() || null } });
            onPick(res.exercise);
        } catch (err) {
            if (err instanceof ApiError && err.status === 422) setFieldErrors(err.errors);
            else setError(err.message || 'Could not create it.');
        } finally {
            setBusy(false);
        }
    }

    const set = (k) => (e) => setForm({ ...form, [k]: e.target.value });

    return (
        <section className="mb-4 rounded-2xl border border-line bg-surface p-4" aria-label="Add exercise">
            <div className="mb-3 flex items-center justify-between">
                <h3 className="font-semibold text-fg">{creating ? 'New exercise' : 'Add an exercise'}</h3>
                <button className="px-1 text-muted hover:text-fg" aria-label="Close" onClick={onClose}>
                    ✕
                </button>
            </div>

            {error && <Notice tone="error">{error}</Notice>}

            {!creating ? (
                <>
                    <Field label="Search" placeholder="e.g. squat" value={q} onChange={(e) => setQ(e.target.value)} />

                    <div className="-mt-1 mb-3 flex flex-wrap gap-2">
                        <button onClick={() => setMuscle('')} className={`${CHIP} ${muscle === '' ? 'border-fg bg-accent text-accent-fg' : 'border-line text-muted'}`}>
                            All
                        </button>
                        {MUSCLES.map(([key, name]) => (
                            <button key={key} onClick={() => setMuscle(key)} className={`${CHIP} ${muscle === key ? 'border-fg bg-accent text-accent-fg' : 'border-line text-muted'}`}>
                                {name}
                            </button>
                        ))}
                    </div>

                    {!list && !error && <p className="text-sm text-muted">Loading…</p>}
                    {list && shown.length === 0 && <p className="text-sm text-faint">No exercise found.</p>}

                    <ul className="max-h-72 space-y-1 overflow-y-auto">
                        {shown.map((ex) => (
                            <li key={ex.id} className="flex items-center gap-1">
                                <button onClick={() => onPick(ex)} className="flex min-w-0 flex-1 items-center justify-between gap-2 rounded-xl px-3 py-2 text-left hover:bg-surface-2">
                                    <span className="truncate text-fg">{ex.name}</span>
                                    <span className="shrink-0 text-xs text-faint">
                                        {label(MUSCLES, ex.muscle_group)} · {label(EQUIPMENT, ex.equipment)}
                                    </span>
                                </button>
                                <ExerciseInfoButton exercise={ex} />
                            </li>
                        ))}
                    </ul>

                    <button className="mt-3 text-sm text-fg underline" onClick={() => setCreating(true)}>
                        Can&apos;t find it? Create your own exercise
                    </button>
                </>
            ) : (
                <form onSubmit={create}>
                    <Field label="Name" value={form.name} onChange={set('name')} maxLength={80} required error={fieldErrors.name?.[0]} />
                    <Select label="Muscle group" value={form.muscle_group} onChange={set('muscle_group')}>
                        {MUSCLES.map(([k, n]) => (
                            <option key={k} value={k}>
                                {n}
                            </option>
                        ))}
                    </Select>
                    <Select label="Equipment" value={form.equipment} onChange={set('equipment')}>
                        {EQUIPMENT.map(([k, n]) => (
                            <option key={k} value={k}>
                                {n}
                            </option>
                        ))}
                    </Select>
                    <Select label="How do you track it?" value={form.tracking} onChange={set('tracking')}>
                        {TRACKING.map(([k, n]) => (
                            <option key={k} value={k}>
                                {n}
                            </option>
                        ))}
                    </Select>
                    <Field
                        label="Video link (optional)"
                        placeholder="https://www.youtube.com/watch?v=…"
                        inputMode="url"
                        value={form.video_url}
                        maxLength={255}
                        onChange={set('video_url')}
                        error={fieldErrors.video_url ? 'Paste the full link, starting with https://' : null}
                    />
                    <label className="mb-4 block">
                        <span className="mb-1.5 block text-sm text-muted">How to do it (optional, one step per line)</span>
                        <textarea
                            rows={3}
                            maxLength={2000}
                            value={form.how_to}
                            onChange={set('how_to')}
                            className="w-full rounded-xl border border-line bg-bg px-3.5 py-2.5 text-fg outline-none focus:border-fg"
                        />
                    </label>
                    <div className="flex gap-2">
                        <Button type="submit" busy={busy} className="flex-1">
                            Create and add
                        </Button>
                        <Button variant="secondary" onClick={() => setCreating(false)}>
                            Back
                        </Button>
                    </div>
                </form>
            )}
        </section>
    );
}
