import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { api } from '../api';
import ExerciseInfoButton from '../ExerciseInfo';
import { prettyDate, shortDate } from '../dates';
import { Notice, Screen } from '../ui';
import { formatVolume, formatWeight, useUnits } from '../units';
import { EQUIPMENT, fmtDuration, label, MUSCLES, setText } from '../workouts';

const CHART_SESSIONS = 12;

const RECORD_TINTS = ['bg-tint-peach', 'bg-tint-lilac', 'bg-tint-mint'];

function Record({ title, value, n = 0 }) {
    return (
        <div className={`rounded-2xl p-4 ${RECORD_TINTS[n % 3]}`}>
            <div className="text-xs text-muted">{title}</div>
            <div className="mt-1 text-xl font-bold text-fg">{value}</div>
        </div>
    );
}

function Bars({ items }) {
    const max = Math.max(...items.map((i) => i.value), 1);

    return (
        <div>
            <div className="flex h-24 items-end gap-1.5">
                {items.map((i, idx) => (
                    <div key={idx} className="flex h-full flex-1 items-end" title={`${i.date}: ${i.text}`} aria-label={`${i.date}: ${i.text}`}>
                        <div className={`w-full rounded-t ${idx === items.length - 1 ? 'bg-fg' : 'bg-faint/40'}`} style={{ height: `${i.value ? Math.max(6, (i.value / max) * 100) : 0}%` }} />
                    </div>
                ))}
            </div>
            <div className="mt-1 flex gap-1.5">
                {items.map((i, idx) => (
                    <span key={idx} className="flex-1 truncate text-center text-[10px] text-faint">
                        {shortDate(i.date)}
                    </span>
                ))}
            </div>
        </div>
    );
}

export default function ExerciseProgressPage() {
    const { id } = useParams();
    const { weightUnit } = useUnits();
    const [data, setData] = useState(null);
    const [error, setError] = useState(null);

    useEffect(() => {
        api(`/exercises/${id}/progress`)
            .then(setData)
            .catch((e) => setError(e.status === 404 ? 'Exercise not found.' : e.message || 'Could not load progress.'));
    }, [id]);

    const footer = <Link to="/workouts" className="underline">← Workouts</Link>;

    if (error) return <Screen title="Progress" footer={footer}><Notice tone="error">{error}</Notice></Screen>;
    if (!data) return <Screen title="Progress" footer={footer}><p className="text-muted">Loading…</p></Screen>;

    const { exercise, sessions, records } = data;
    const t = exercise.tracking;

    // What the chart shows depends on how the exercise is tracked.
    const chart = {
        weight_reps: { title: `Estimated 1-rep max (${weightUnit})`, value: (s) => s.est_1rm, text: (s) => formatWeight(s.est_1rm, weightUnit) },
        reps: { title: 'Most reps in one set', value: (s) => s.max_reps, text: (s) => `${s.max_reps} reps` },
        time: { title: 'Longest hold or effort', value: (s) => s.max_duration_sec, text: (s) => fmtDuration(s.max_duration_sec) },
    }[t];

    const bars = sessions.slice(-CHART_SESSIONS).map((s) => ({ date: s.date, value: chart.value(s), text: chart.text(s) }));

    return (
        <Screen title={exercise.name} footer={footer}>
            <p className="-mt-3 mb-3 text-sm text-muted">
                {label(MUSCLES, exercise.muscle_group)} · {label(EQUIPMENT, exercise.equipment)}
            </p>
            <div className="mb-5">
                <ExerciseInfoButton exercise={exercise} label="How to do it" />
            </div>

            {sessions.length === 0 ? (
                <Notice tone="info">No sets logged for this exercise yet. Add it to a workout and your progress shows up here.</Notice>
            ) : (
                <>
                    <div className="mb-4 grid grid-cols-2 gap-3">
                        {t === 'weight_reps' && (
                            <>
                                <Record n={0} title="Heaviest set" value={formatWeight(records.max_weight_kg, weightUnit)} />
                                <Record n={1} title="Best est. 1-rep max" value={formatWeight(records.best_1rm, weightUnit)} />
                                <Record n={2} title="Best session volume" value={formatVolume(records.best_volume_kg, weightUnit)} />
                                <Record title="Most reps in a set" value={records.max_reps} />
                            </>
                        )}
                        {t === 'reps' && <Record title="Most reps in a set" value={records.max_reps} />}
                        {t === 'time' && <Record title="Longest" value={fmtDuration(records.max_duration_sec)} />}
                        <Record n={1} title="Sessions" value={sessions.length} />
                    </div>

                    <div className="mb-6 rounded-3xl bg-surface p-5 shadow-sm shadow-black/5">
                        <div className="mb-3 text-sm text-muted">{chart.title}</div>
                        <Bars items={bars} />
                    </div>

                    <h2 className="mb-2 text-lg font-semibold text-fg">History</h2>
                    <ul className="space-y-2">
                        {[...sessions].reverse().map((s) => (
                            <li key={`${s.workout_id}-${s.date}`}>
                                <Link to={`/workouts/${s.workout_id}`} className="block rounded-2xl bg-surface px-4 py-3 shadow-sm shadow-black/5 hover:shadow-md">
                                    <div className="text-fg">{prettyDate(s.date)}</div>
                                    <div className="text-xs text-muted">{s.sets.map((x) => setText(t, x, weightUnit)).join('  ·  ')}</div>
                                </Link>
                            </li>
                        ))}
                    </ul>
                    {t === 'weight_reps' && <p className="mt-4 text-xs text-faint">1-rep max is an estimate from your reps and weight, a guide for comparing sessions.</p>}
                </>
            )}
        </Screen>
    );
}
