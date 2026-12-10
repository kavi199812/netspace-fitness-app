import { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { api } from '../api';
import { prettyDate } from '../dates';
import ExerciseInfoButton from '../ExerciseInfo';
import ExercisePicker from '../ExercisePicker';
import { Button, Notice, Screen } from '../ui';
import { formatVolume, kgToDisplay, useUnits } from '../units';
import { label, MUSCLES, sessionVolume, setPayload, setText } from '../workouts';

const INPUT = 'w-full rounded-xl border border-line bg-bg px-2 py-1.5 text-center text-fg outline-none focus:border-fg';

// One grid per exercise type, so the columns line up between the header, the sets and the add row.
const GRID = {
    weight_reps: 'grid grid-cols-[1.75rem_1fr_4.5rem_4rem_2rem] items-center gap-2',
    reps: 'grid grid-cols-[1.75rem_1fr_5rem_2rem] items-center gap-2',
    time: 'grid grid-cols-[1.75rem_1fr_6rem_2rem] items-center gap-2',
};
const headFor = (tracking, weightUnit) => ({
    weight_reps: ['#', 'Last time', weightUnit, 'reps', ''],
    reps: ['#', 'Last time', 'reps', ''],
    time: ['#', 'Last time', 'seconds', ''],
}[tracking]);

function SetFields({ tracking, vals, onChange, onBlur, weightUnit }) {
    const field = (key, aria) => (
        <input
            inputMode="decimal"
            aria-label={aria}
            value={vals[key]}
            onChange={(e) => onChange({ ...vals, [key]: e.target.value })}
            onBlur={onBlur}
            className={INPUT}
        />
    );

    if (tracking === 'weight_reps') return <>{field('weight', `Weight in ${weightUnit}`)}{field('reps', 'Reps')}</>;
    if (tracking === 'reps') return field('reps', 'Reps');

    return field('sec', 'Seconds');
}

/** A logged set. Edit the numbers and leave the box: it saves itself. */
function SetRow({ index, tracking, set, previous, onSaved, onDelete, unit, weightUnit }) {
    const [vals, setVals] = useState({ weight: kgToDisplay(set.weight_kg, unit), reps: set.reps ?? '', sec: set.duration_sec ?? '' });
    const [err, setErr] = useState(null);

    async function commit() {
        const body = setPayload(tracking, vals, unit);
        if (!body) return setErr('Enter numbers');

        const same =
            (body.weight_kg ?? set.weight_kg) === set.weight_kg && (body.reps ?? set.reps) === set.reps && (body.duration_sec ?? set.duration_sec) === set.duration_sec;
        if (same) return setErr(null);

        try {
            const res = await api(`/sets/${set.id}`, { method: 'PATCH', body });
            onSaved(res.set);
            setErr(null);
        } catch (e) {
            setErr(e.message || 'Could not save');
        }
    }

    return (
        <li>
            <div className={GRID[tracking]}>
                <span className="text-sm text-muted">{index + 1}</span>
                <span className="truncate text-xs text-faint">{previous ? setText(tracking, previous, unit) : '—'}</span>
                <SetFields tracking={tracking} vals={vals} onChange={setVals} onBlur={commit} weightUnit={weightUnit} />
                <button aria-label={`Delete set ${index + 1}`} className="text-muted hover:text-danger" onClick={onDelete}>
                    ✕
                </button>
            </div>
            {err && <div className="mt-1 text-xs text-danger">{err}</div>}
        </li>
    );
}

function ExerciseCard({ entry, update, onRemove }) {
    const { weightUnit } = useUnits();
    const { exercise, sets, previous } = entry;
    const t = exercise.tracking;

    // The next set starts from your last set, or from what you did last time.
    const [draft, setDraft] = useState(() => {
        const base = sets[sets.length - 1] ?? previous[sets.length] ?? previous[previous.length - 1] ?? {};

        return { weight: kgToDisplay(base.weight_kg, weightUnit), reps: base.reps ?? '', sec: base.duration_sec ?? '' };
    });
    const [err, setErr] = useState(null);
    const [busy, setBusy] = useState(false);

    async function add() {
        const body = setPayload(t, draft, weightUnit);
        if (!body) return setErr('Enter the numbers for this set first.');

        setBusy(true);
        try {
            const res = await api(`/workout-exercises/${entry.id}/sets`, { method: 'POST', body });
            update((e) => ({ ...e, sets: [...e.sets, res.set] }));
            setErr(null);
        } catch (e) {
            setErr(e.message || 'Could not add the set.');
        } finally {
            setBusy(false);
        }
    }

    async function removeSet(set) {
        try {
            await api(`/sets/${set.id}`, { method: 'DELETE' });
            update((e) => ({ ...e, sets: e.sets.filter((s) => s.id !== set.id) }));
        } catch (e) {
            setErr(e.message || 'Could not delete the set.');
        }
    }

    return (
        <section className="mb-4 rounded-3xl bg-surface p-5 shadow-sm shadow-black/5">
            <div className="mb-3 flex items-start justify-between gap-2">
                <div>
                    <div className="flex items-center gap-2">
                        <Link to={`/exercises/${exercise.id}`} className="font-semibold text-fg hover:underline">
                            {exercise.name}
                        </Link>
                        <ExerciseInfoButton exercise={exercise} coachVideo={entry.video_url} />
                    </div>
                    <div className="text-xs text-faint">
                        {label(MUSCLES, exercise.muscle_group)}
                        {entry.target_sets ? ` · Target ${entry.target_sets}${entry.target_reps ? ` × ${entry.target_reps}` : ' sets'}` : ''}
                    </div>
                    {entry.note && <div className="mt-1 text-xs text-warn">Coach: {entry.note}</div>}
                </div>
                <button aria-label={`Remove ${exercise.name}`} className="px-1 text-muted hover:text-danger" onClick={onRemove}>
                    ✕
                </button>
            </div>

            <div className={`${GRID[t]} mb-1 text-center text-xs text-faint`}>
                {headFor(t, weightUnit).map((h, i) => (
                    <span key={i} className={i === 1 ? 'text-left' : ''}>
                        {h}
                    </span>
                ))}
            </div>

            <ul className="space-y-2">
                {sets.map((s, i) => (
                    <SetRow
                        key={s.id}
                        index={i}
                        tracking={t}
                        set={s}
                        previous={previous[i]}
                        unit={weightUnit}
                        weightUnit={weightUnit}
                        onSaved={(saved) => update((e) => ({ ...e, sets: e.sets.map((x) => (x.id === saved.id ? saved : x)) }))}
                        onDelete={() => removeSet(s)}
                    />
                ))}
            </ul>

            <div className={`${GRID[t]} mt-2`} onKeyDown={(e) => e.key === 'Enter' && !busy && add()}>
                <span className="text-sm text-faint">{sets.length + 1}</span>
                <span className="truncate text-xs text-faint">{previous[sets.length] ? setText(t, previous[sets.length], weightUnit) : '—'}</span>
                <SetFields tracking={t} vals={draft} onChange={setDraft} weightUnit={weightUnit} />
                <button aria-label="Add set" disabled={busy} onClick={add} className="flex size-8 items-center justify-center rounded-full bg-accent text-accent-fg disabled:opacity-50">
                    ＋
                </button>
            </div>
            {err && <div className="mt-2 text-xs text-danger">{err}</div>}
        </section>
    );
}

export default function WorkoutPage() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { weightUnit } = useUnits();

    const [w, setW] = useState(null);
    const [name, setName] = useState('');
    const [notes, setNotes] = useState('');
    const [error, setError] = useState(null);
    const [note, setNote] = useState(null);
    const [picking, setPicking] = useState(false);
    const [busy, setBusy] = useState(null);

    useEffect(() => {
        api(`/workouts/${id}`)
            .then((r) => {
                setW(r.workout);
                setName(r.workout.name ?? '');
                setNotes(r.workout.notes ?? '');
            })
            .catch((e) => setError(e.status === 404 ? 'Workout not found.' : e.message || 'Could not load the workout.'));
    }, [id]);

    const footer = <Link to="/workouts" className="underline">← Workouts</Link>;

    if (error && !w) return <Screen title="Workout" footer={footer}><Notice tone="error">{error}</Notice></Screen>;
    if (!w) return <Screen title="Workout" footer={footer}><p className="text-muted">Loading…</p></Screen>;

    const updateEntry = (entryId, fn) => setW((p) => ({ ...p, exercises: p.exercises.map((e) => (e.id === entryId ? fn(e) : e)) }));

    async function run(key, fn) {
        setBusy(key);
        setError(null);
        setNote(null);

        try {
            await fn();
        } catch (e) {
            setError(e.message || 'Something went wrong.');
        } finally {
            setBusy(null);
        }
    }

    const patch = (body, key) =>
        run(key, async () => {
            const r = await api(`/workouts/${id}`, { method: 'PATCH', body });
            setW((p) => ({ ...p, name: r.workout.name, notes: r.workout.notes, finished: r.workout.finished }));
        });

    const addExercise = (ex) =>
        run('add', async () => {
            const r = await api(`/workouts/${id}/exercises`, { method: 'POST', body: { exercise_id: ex.id } });
            setW((p) => ({ ...p, exercises: [...p.exercises, r.exercise] }));
            setPicking(false);
        });

    function removeEntry(entry) {
        if (entry.sets.length > 0 && !window.confirm(`Remove ${entry.exercise.name} and its ${entry.sets.length} logged sets?`)) return;

        run('remove', async () => {
            await api(`/workout-exercises/${entry.id}`, { method: 'DELETE' });
            setW((p) => ({ ...p, exercises: p.exercises.filter((e) => e.id !== entry.id) }));
        });
    }

    function saveRoutine() {
        const routineName = window.prompt('Name for this routine:', w.name || '');
        if (!routineName?.trim()) return;

        run('routine', async () => {
            await api(`/workouts/${id}/save-as-routine`, { method: 'POST', body: { name: routineName.trim() } });
            setNote(`Saved as "${routineName.trim()}". Find it under Routines.`);
        });
    }

    function deleteWorkout() {
        if (!window.confirm('Delete this whole workout? This cannot be undone.')) return;

        run('delete', async () => {
            await api(`/workouts/${id}`, { method: 'DELETE' });
            navigate('/workouts');
        });
    }

    const totalSets = w.exercises.reduce((n, e) => n + e.sets.length, 0);
    const volume = sessionVolume(w.exercises);

    return (
        <Screen title={w.finished ? 'Workout done' : 'Workout'} footer={footer}>
            {error && <Notice tone="error">{error}</Notice>}
            {note && <Notice tone="info">{note}</Notice>}

            <input
                aria-label="Workout name"
                placeholder="Workout name (optional)"
                value={name}
                maxLength={80}
                onChange={(e) => setName(e.target.value)}
                onBlur={() => name.trim() !== (w.name ?? '') && patch({ name: name.trim() || null }, 'name')}
                className="mb-1 w-full border-b border-line bg-transparent pb-2 text-xl font-semibold text-fg outline-none placeholder:text-faint focus:border-fg"
            />
            <p className="mb-5 text-sm text-muted">
                {prettyDate(w.performed_on)} · {totalSets} set{totalSets === 1 ? '' : 's'}
                {volume > 0 ? ` · ${formatVolume(volume, weightUnit)} lifted` : ''}
            </p>

            {w.plan && (
                <div className="mb-4 rounded-3xl bg-tint-peach p-5 text-sm">
                    <div className="text-xs font-medium uppercase tracking-wide text-muted">Coach plan</div>
                    <div className="text-fg">
                        {w.plan.plan_name}
                        {w.plan.coach_name ? ` · Coach ${w.plan.coach_name}` : ''} · {w.plan.weekday_name}
                    </div>
                    {w.plan.notes && <p className="mt-2 text-muted">{w.plan.notes}</p>}
                </div>
            )}

            {w.finished && (
                <Notice tone="info">
                    Finished ✓ Nice work. You can still edit sets below, or{' '}
                    <button className="underline" onClick={() => patch({ finished: false }, 'finish')}>
                        reopen the workout
                    </button>
                    .
                </Notice>
            )}

            {w.exercises.length === 0 && !picking && <p className="mb-4 text-sm text-faint">No exercises yet. Add your first one.</p>}

            {w.exercises.map((entry) => (
                <ExerciseCard key={entry.id} entry={entry} update={(fn) => updateEntry(entry.id, fn)} onRemove={() => removeEntry(entry)} />
            ))}

            {picking ? (
                <ExercisePicker onPick={addExercise} onClose={() => setPicking(false)} />
            ) : (
                <Button variant="secondary" onClick={() => setPicking(true)} busy={busy === 'add'} className="mb-6 w-full">
                    ＋ Add exercise
                </Button>
            )}

            <label className="mb-6 block">
                <span className="mb-1.5 block text-sm text-muted">Notes</span>
                <textarea
                    value={notes}
                    maxLength={2000}
                    rows={3}
                    onChange={(e) => setNotes(e.target.value)}
                    onBlur={() => notes !== (w.notes ?? '') && patch({ notes }, 'notes')}
                    placeholder="How did it feel?"
                    className="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-fg outline-none placeholder:text-faint focus:border-fg"
                />
            </label>

            {!w.finished && (
                <Button onClick={() => patch({ finished: true }, 'finish')} busy={busy === 'finish'} disabled={totalSets === 0} className="mb-3 w-full">
                    Finish workout
                </Button>
            )}
            <Button variant="secondary" onClick={saveRoutine} busy={busy === 'routine'} disabled={w.exercises.length === 0} className="mb-3 w-full">
                Save as a routine
            </Button>
            <button className="block w-full py-2 text-sm text-muted hover:text-danger" onClick={deleteWorkout}>
                Delete this workout
            </button>
        </Screen>
    );
}
