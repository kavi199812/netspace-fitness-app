import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { api, ApiError } from '../api';
import { prettyDate, todayStr } from '../dates';
import { Button, Notice, Screen } from '../ui';
import { formatVolume, useUnits } from '../units';
import { LEVEL_LABEL, PLACE_LABEL } from '../workouts';

const CHIP = 'rounded-full bg-white/60 px-2.5 py-0.5 text-xs font-medium text-fg dark:bg-black/25';

// Routine cards take turns being peach, lilac and mint.
const CARD_TINTS = ['bg-tint-peach', 'bg-tint-lilac', 'bg-tint-mint'];
const SHOWN = 4;

export default function WorkoutsPage() {
    const navigate = useNavigate();
    const { weightUnit } = useUnits();
    const [routines, setRoutines] = useState(null);
    const [workouts, setWorkouts] = useState(null);
    const [hasMore, setHasMore] = useState(false);
    const [page, setPage] = useState(1);
    const [error, setError] = useState(null);
    const [starting, setStarting] = useState(null); // 'empty' or a routine id
    const [showAll, setShowAll] = useState(false);

    useEffect(() => {
        Promise.all([api('/routines'), api('/workouts')])
            .then(([r, h]) => {
                setRoutines(r.routines);
                setWorkouts(h.workouts);
                setHasMore(h.has_more);
            })
            .catch((e) => setError(e instanceof ApiError ? e.message : 'Could not load your workouts.'));
    }, []);

    async function start(routineId = null) {
        setStarting(routineId ?? 'empty');
        setError(null);

        try {
            const res = await api('/workouts', { method: 'POST', body: { performed_on: todayStr(), routine_id: routineId } });
            navigate(`/workouts/${res.workout.id}`);
        } catch (e) {
            setError(e.message || 'Could not start the workout.');
            setStarting(null);
        }
    }

    async function loadMore() {
        try {
            const res = await api(`/workouts?page=${page + 1}`);
            setWorkouts((w) => [...w, ...res.workouts]);
            setHasMore(res.has_more);
            setPage(page + 1);
        } catch (e) {
            setError(e.message || 'Could not load more.');
        }
    }

    async function removeRoutine(routine) {
        if (!window.confirm(`Delete the routine "${routine.name}"? Your past workouts stay.`)) return;

        try {
            await api(`/routines/${routine.id}`, { method: 'DELETE' });
            setRoutines((list) => list.filter((r) => r.id !== routine.id));
        } catch (e) {
            setError(e.message || 'Could not delete it.');
        }
    }

    const unfinished = workouts?.[0] && !workouts[0].finished ? workouts[0] : null;
    const visibleRoutines = routines && !showAll ? routines.slice(0, SHOWN) : routines;

    return (
        <Screen title="Workouts" footer={<Link to="/" className="underline">← Main menu</Link>}>
            {error && <Notice tone="error">{error}</Notice>}

            {unfinished && (
                <Link to={`/workouts/${unfinished.id}`} className="mb-4 block rounded-3xl bg-mint p-5 text-mint-fg [--accent-fg:#ffffff] [--accent:#16241a] [--fg:#16241a] [--muted:#41563f] [--faint:#5d7459] hover:opacity-90">
                    <div className="text-xs font-medium uppercase tracking-wide text-muted">Continue</div>
                    <div className="font-semibold text-fg">{unfinished.name || 'Workout'}</div>
                    <div className="text-sm text-muted">
                        {prettyDate(unfinished.performed_on)} · {unfinished.set_count} sets logged
                    </div>
                </Link>
            )}

            <Button onClick={() => start(null)} busy={starting === 'empty'} className="mb-8 w-full">
                ＋ Start an empty workout
            </Button>

            <h2 className="mb-3 text-lg font-semibold text-fg">Routines</h2>
            {!routines && !error && <p className="text-muted">Loading…</p>}

            <ul className="mb-2 space-y-3">
                {visibleRoutines?.map((r, i) => (
                    <li key={r.id} className={`rounded-3xl p-5 ${CARD_TINTS[i % CARD_TINTS.length]}`}>
                        <div className="flex items-start justify-between gap-2">
                            <div>
                                <div className="font-semibold text-fg">{r.name}</div>
                                <div className="mt-1 flex flex-wrap gap-1.5">
                                    {r.level && <span className={CHIP}>{LEVEL_LABEL[r.level]}</span>}
                                    {r.place && <span className={CHIP}>{PLACE_LABEL[r.place]}</span>}
                                    {r.custom && <span className={CHIP}>Mine</span>}
                                </div>
                            </div>
                            {r.custom && (
                                <button aria-label={`Delete ${r.name}`} className="px-1 text-muted hover:text-danger" onClick={() => removeRoutine(r)}>
                                    ✕
                                </button>
                            )}
                        </div>
                        {r.description && <p className="mt-2 text-sm text-muted">{r.description}</p>}
                        <p className="mt-2 text-xs text-faint">
                            {r.exercises
                                .slice(0, 3)
                                .map((e) => e.name)
                                .join(', ')}
                            {r.exercises.length > 3 ? ` +${r.exercises.length - 3} more` : ''}
                        </p>
                        <Button variant="secondary" onClick={() => start(r.id)} busy={starting === r.id} className="mt-3 w-full">
                            Start this routine
                        </Button>
                    </li>
                ))}
            </ul>
            {routines && routines.length > SHOWN && (
                <button className="mb-8 text-sm text-fg underline" onClick={() => setShowAll(!showAll)}>
                    {showAll ? 'Show fewer routines' : `Show all ${routines.length} routines`}
                </button>
            )}

            <h2 className="mb-3 mt-6 text-lg font-semibold text-fg">History</h2>
            {workouts?.length === 0 && <p className="text-sm text-faint">No workouts yet. Start one above.</p>}

            <ul className="space-y-2">
                {workouts?.map((w) => (
                    <li key={w.id}>
                        <Link to={`/workouts/${w.id}`} className="flex items-center justify-between rounded-2xl bg-surface px-4 py-3 shadow-sm shadow-black/5 hover:shadow-md">
                            <div>
                                <div className="text-fg">{w.name || 'Workout'}</div>
                                <div className="text-xs text-muted">
                                    {prettyDate(w.performed_on)} · {w.exercise_count} exercise{w.exercise_count === 1 ? '' : 's'} · {w.set_count} set{w.set_count === 1 ? '' : 's'}
                                    {w.volume_kg > 0 ? ` · ${formatVolume(w.volume_kg, weightUnit)}` : ''}
                                </div>
                            </div>
                            {!w.finished && <span className={CHIP}>In progress</span>}
                        </Link>
                    </li>
                ))}
            </ul>
            {hasMore && (
                <Button variant="secondary" onClick={loadMore} className="mt-3 w-full">
                    Load more
                </Button>
            )}
        </Screen>
    );
}
