import { useCallback, useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { api, ApiError } from '../api';
import ExerciseInfoButton from '../ExerciseInfo';
import { addDays, shortDate, todayStr, weekdayLetter } from '../dates';
import { ArrowButton, Button, Notice, ProgressBar, Screen } from '../ui';

const STATUS = {
    done: { text: 'Done ✓', cls: 'border-fg bg-accent text-accent-fg' },
    in_progress: { text: 'In progress', cls: 'border-fg text-fg' },
    today: { text: 'Today', cls: 'border-fg text-fg' },
    missed: { text: 'Missed', cls: 'border-warn/60 text-warn' },
    upcoming: { text: 'Upcoming', cls: 'border-line text-muted' },
    rest: { text: 'Rest', cls: 'border-line text-faint' },
};

function StatusChip({ status }) {
    const s = STATUS[status];

    return <span className={`rounded-full border px-2.5 py-0.5 text-xs font-medium ${s.cls}`}>{s.text}</span>;
}

/** Seven small circles, one per weekday, so the week can be read at a glance. */
function WeekStrip({ days }) {
    return (
        <div className="mb-4 flex justify-between">
            {days.map((d) => {
                const look =
                    d.status === 'done' ? 'bg-accent text-accent-fg border-fg'
                    : d.status === 'in_progress' || d.status === 'today' ? 'border-fg text-fg'
                    : d.status === 'missed' ? 'border-warn text-warn'
                    : d.status === 'rest' ? 'border-transparent text-faint'
                    : 'border-line text-muted';

                return (
                    <div key={d.id} className="flex flex-col items-center gap-1" title={`${d.weekday_name}: ${STATUS[d.status].text}`}>
                        <span className="text-xs text-faint">{weekdayLetter(d.date)}</span>
                        <span className={`flex size-9 items-center justify-center rounded-full border text-sm ${look}`}>
                            {d.status === 'done' ? '✓' : d.status === 'missed' ? '✕' : d.status === 'rest' ? '–' : d.exercise_count}
                        </span>
                    </div>
                );
            })}
        </div>
    );
}

function DayCard({ day, onStart, starting }) {
    const [open, setOpen] = useState(day.status === 'today' || day.status === 'in_progress');
    const training = day.status !== 'rest';

    return (
        <li className={`rounded-3xl p-5 ${day.status === 'today' ? 'bg-mint text-mint-fg [--accent-fg:#ffffff] [--accent:#16241a] [--fg:#16241a] [--muted:#41563f] [--faint:#5d7459]' : 'bg-surface shadow-sm shadow-black/5'}`}>
            <button className="flex w-full items-center justify-between text-left" onClick={() => setOpen(!open)} aria-expanded={open}>
                <div>
                    <div className="font-semibold text-fg">
                        {day.weekday_name} <span className="font-normal text-muted">· {shortDate(day.date)}</span>
                    </div>
                    <div className="text-sm text-muted">{day.title || (training ? `${day.exercise_count} exercise${day.exercise_count === 1 ? '' : 's'}` : 'Rest day')}</div>
                </div>
                <StatusChip status={day.status} />
            </button>

            {open && (
                <div className="mt-3 border-t border-line pt-3">
                    {!training && <p className="text-sm text-muted">{day.notes || 'Rest and recover. Sleep, water and food matter today.'}</p>}

                    {training && (
                        <>
                            <ul className="space-y-2">
                                {day.exercises.map((e) => (
                                    <li key={e.id} className="text-sm">
                                        <span className="text-fg">{e.exercise.name}</span>
                                        <span className="text-muted">
                                            {' '}
                                            · {e.target_sets} × {e.target_reps || (e.exercise.tracking === 'time' ? 'time' : 'reps')}
                                        </span>{' '}
                                        <span className="align-middle">
                                            <ExerciseInfoButton exercise={e.exercise} coachVideo={e.video_url} />
                                        </span>
                                        {e.note && <div className="text-xs text-warn">Coach: {e.note}</div>}
                                    </li>
                                ))}
                            </ul>
                            {day.notes && <p className="mt-3 rounded-xl bg-surface-2 px-3 py-2 text-sm text-muted">Coach note: {day.notes}</p>}

                            <div className="mt-4">
                                {day.status === 'done' ? (
                                    <Link to={`/workouts/${day.workout_id}`} className="block text-center text-sm text-fg underline">
                                        View the workout you logged
                                    </Link>
                                ) : day.status === 'in_progress' ? (
                                    <Link to={`/workouts/${day.workout_id}`} className="block rounded-full bg-accent px-5 py-2.5 text-center font-semibold text-accent-fg hover:opacity-90">
                                        Continue workout
                                    </Link>
                                ) : (
                                    <Button onClick={() => onStart(day)} busy={starting === day.id} className="w-full" variant={day.status === 'today' ? 'primary' : 'secondary'}>
                                        {day.status === 'missed' ? 'Do it now' : day.status === 'upcoming' ? 'Start early' : 'Start workout'}
                                    </Button>
                                )}
                            </div>
                        </>
                    )}
                </div>
            )}
        </li>
    );
}

export default function PlanPage() {
    const navigate = useNavigate();
    const today = todayStr();

    const [plans, setPlans] = useState(null);
    const [week, setWeek] = useState(null);
    const [adherence, setAdherence] = useState(null);
    const [anchor, setAnchor] = useState(today);
    const [error, setError] = useState(null);
    const [starting, setStarting] = useState(null);

    const active = plans?.find((p) => p.is_active) ?? null;

    const loadPlans = useCallback(async () => {
        try {
            setPlans((await api('/plans')).plans);
        } catch (e) {
            setError(e instanceof ApiError ? e.message : 'Could not load your plans.');
        }
    }, []);

    useEffect(() => {
        loadPlans();
    }, [loadPlans]);

    const activeId = active?.id;

    useEffect(() => {
        if (!activeId) return;
        setWeek(null);

        Promise.all([api(`/plans/${activeId}/week?today=${today}&date=${anchor}`), api(`/plans/${activeId}/adherence?today=${today}&weeks=6`)])
            .then(([w, a]) => {
                setWeek(w);
                setAdherence(a.weeks);
            })
            .catch((e) => setError(e.message || 'Could not load the week.'));
    }, [activeId, anchor, today]);

    async function start(day) {
        setStarting(day.id);
        setError(null);

        try {
            const res = await api('/workouts', { method: 'POST', body: { performed_on: today, plan_day_id: day.id } });
            navigate(`/workouts/${res.workout.id}`);
        } catch (e) {
            setError(e.message || 'Could not start the workout.');
            setStarting(null);
        }
    }

    async function makeActive(plan) {
        try {
            await api(`/plans/${plan.id}`, { method: 'PATCH', body: { is_active: true } });
            setAnchor(today);
            await loadPlans();
        } catch (e) {
            setError(e.message || 'Could not switch plans.');
        }
    }

    async function remove(plan) {
        if (!window.confirm(`Delete the plan "${plan.name}"? Workouts you already logged stay.`)) return;

        try {
            await api(`/plans/${plan.id}`, { method: 'DELETE' });
            setWeek(null);
            await loadPlans();
        } catch (e) {
            setError(e.message || 'Could not delete the plan.');
        }
    }

    const footer = <Link to="/" className="underline">← Main menu</Link>;

    if (!plans && !error) return <Screen title="Coach plan" footer={footer}><p className="text-muted">Loading…</p></Screen>;

    if (plans?.length === 0) {
        return (
            <Screen title="Coach plan" footer={footer}>
                <p className="mb-4 text-muted">
                    Did your coach give you a training schedule? Add it here once, day by day. Then the app tells you what to do each day, and keeps track of what you finished.
                </p>
                <Link to="/plan/new" className="block rounded-full bg-accent px-5 py-3 text-center font-semibold text-accent-fg hover:opacity-90">
                    ＋ Add my coach&apos;s plan
                </Link>
            </Screen>
        );
    }

    const progress = week?.progress;
    const others = plans?.filter((p) => !p.is_active) ?? [];
    const isThisWeek = week && week.week_start === weekStartOf(today);

    return (
        <Screen title="Coach plan" footer={footer}>
            {error && <Notice tone="error">{error}</Notice>}

            {!active && (
                <Notice tone="warn">No plan is active. Choose one below to see your week.</Notice>
            )}

            {active && (
                <div className="mb-5 rounded-3xl bg-tint-lilac p-5">
                    <div className="flex items-start justify-between gap-2">
                        <div>
                            <div className="text-lg font-semibold text-fg">{active.name}</div>
                            <div className="text-sm text-muted">
                                {active.coach_name ? `Coach ${active.coach_name}` : 'Your plan'}
                                {progress?.state === 'running' && progress.week && ` · Week ${progress.week}${progress.weeks ? ` of ${progress.weeks}` : ''}`}
                                {progress?.state === 'not_started' && ` · Starts ${shortDate(progress.starts_on)}`}
                                {progress?.state === 'finished' && ' · Plan finished'}
                            </div>
                        </div>
                        <Link to={`/plan/${active.id}/edit`} className="rounded-full border border-line px-3 py-1 text-sm text-fg hover:border-faint">
                            Edit
                        </Link>
                    </div>
                    {active.notes && (
                        <details className="mt-3 text-sm text-muted">
                            <summary className="cursor-pointer text-fg">Coach notes</summary>
                            <p className="mt-2 whitespace-pre-line">{active.notes}</p>
                        </details>
                    )}
                </div>
            )}

            {active && !week && !error && <p className="text-muted">Loading week…</p>}

            {week && (
                <>
                    <div className="mb-3 flex items-center justify-between">
                        <ArrowButton direction="left" label="Previous week" onClick={() => setAnchor(addDays(anchor, -7))} />
                        <div className="text-center">
                            <div className="font-semibold text-fg">{isThisWeek ? 'This week' : `Week of ${shortDate(week.week_start)}`}</div>
                            <div className="text-xs text-muted">
                                {week.summary.done} of {week.summary.planned} sessions done
                            </div>
                            {!isThisWeek && (
                                <button className="text-xs text-fg underline" onClick={() => setAnchor(today)}>
                                    Back to this week
                                </button>
                            )}
                        </div>
                        <ArrowButton direction="right" label="Next week" onClick={() => setAnchor(addDays(anchor, 7))} />
                    </div>

                    <div className="mb-4">
                        <ProgressBar value={week.summary.done} max={week.summary.planned} />
                    </div>
                    <WeekStrip days={week.days} />

                    <ul className="space-y-3">
                        {week.days.map((d) => (
                            <DayCard key={`${week.week_start}-${d.id}`} day={d} onStart={start} starting={starting} />
                        ))}
                    </ul>

                    {adherence?.length > 0 && (
                        <section className="mt-8">
                            <h2 className="mb-2 text-lg font-semibold text-fg">Last weeks</h2>
                            <ul className="space-y-2">
                                {[...adherence].reverse().map((w) => (
                                    <li key={w.week_start} className="rounded-2xl bg-surface px-4 py-3 shadow-sm shadow-black/5">
                                        <div className="mb-1.5 flex justify-between text-sm">
                                            <span className="text-muted">Week of {shortDate(w.week_start)}</span>
                                            <span className="text-fg">
                                                {w.done} / {w.planned}
                                            </span>
                                        </div>
                                        <ProgressBar value={w.done} max={w.planned} />
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                </>
            )}

            {others.length > 0 && (
                <section className="mt-8">
                    <h2 className="mb-2 text-lg font-semibold text-fg">Other plans</h2>
                    <ul className="space-y-2">
                        {others.map((p) => (
                            <li key={p.id} className="flex items-center justify-between rounded-2xl bg-surface px-4 py-3 shadow-sm shadow-black/5">
                                <div>
                                    <div className="text-fg">{p.name}</div>
                                    <div className="text-xs text-muted">
                                        {p.coach_name ? `Coach ${p.coach_name} · ` : ''}
                                        {p.training_days} training day{p.training_days === 1 ? '' : 's'}
                                    </div>
                                </div>
                                <div className="flex items-center gap-2">
                                    <button className="rounded-full border border-line px-3 py-1 text-sm text-fg hover:border-faint" onClick={() => makeActive(p)}>
                                        Use
                                    </button>
                                    <Link to={`/plan/${p.id}/edit`} className="px-1 text-sm text-muted underline">
                                        Edit
                                    </Link>
                                    <button aria-label={`Delete ${p.name}`} className="px-1 text-muted hover:text-danger" onClick={() => remove(p)}>
                                        ✕
                                    </button>
                                </div>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            <Link to="/plan/new" className="mt-6 block rounded-full border border-line bg-surface px-5 py-2.5 text-center font-semibold text-fg hover:border-faint">
                ＋ Add another plan
            </Link>
            {active && (
                <button className="mx-auto mt-4 block text-sm text-muted hover:text-danger" onClick={() => remove(active)}>
                    Delete this plan
                </button>
            )}
        </Screen>
    );
}

/** Monday of the week containing the given local YYYY-MM-DD date. */
function weekStartOf(str) {
    const [y, m, d] = str.split('-').map(Number);
    const date = new Date(y, m - 1, d);
    const back = (date.getDay() + 6) % 7; // Monday = 0
    date.setDate(date.getDate() - back);

    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}
