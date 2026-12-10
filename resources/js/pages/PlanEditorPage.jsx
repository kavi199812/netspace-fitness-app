import { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { api, ApiError } from '../api';
import ExerciseInfoButton from '../ExerciseInfo';
import ExercisePicker from '../ExercisePicker';
import { Button, Field, Notice, Screen } from '../ui';

const WEEKDAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
const SMALL = 'w-full rounded-xl border border-line bg-bg px-2.5 py-1.5 text-fg outline-none placeholder:text-faint focus:border-fg';

/** One exercise inside a day: sets, reps, the coach's remark, and order/remove buttons. */
function ExerciseRow({ item, first, last, onSaved, onMove, onRemove }) {
    const [sets, setSets] = useState(String(item.target_sets));
    const [reps, setReps] = useState(item.target_reps ?? '');
    const [note, setNote] = useState(item.note ?? '');
    const [video, setVideo] = useState(item.video_url ?? '');
    const [err, setErr] = useState(null);

    async function save() {
        const n = Number(sets);
        if (!Number.isInteger(n) || n < 1 || n > 20) return setErr('Sets: 1 to 20');

        const body = { target_sets: n, target_reps: reps.trim() || null, note: note.trim() || null, video_url: video.trim() || null };
        const same =
            body.target_sets === item.target_sets && body.target_reps === item.target_reps && body.note === item.note && body.video_url === item.video_url;
        if (same) return setErr(null);

        try {
            const res = await api(`/plan-day-exercises/${item.id}`, { method: 'PATCH', body });
            onSaved(res.exercise);
            setErr(null);
        } catch (e) {
            setErr(e.errors?.video_url ? 'Video link: paste the full link, starting with https://' : e.message || 'Could not save');
        }
    }

    return (
        <li className="rounded-xl border border-line bg-bg p-3">
            <div className="mb-2 flex items-center justify-between gap-2">
                <span className="flex items-center gap-2">
                    <span className="font-medium text-fg">{item.exercise.name}</span>
                    <ExerciseInfoButton exercise={item.exercise} coachVideo={item.video_url} />
                </span>
                <span className="flex items-center gap-1">
                    <button aria-label="Move up" disabled={first} onClick={onMove('up')} className="px-1.5 text-muted hover:text-fg disabled:opacity-25">↑</button>
                    <button aria-label="Move down" disabled={last} onClick={onMove('down')} className="px-1.5 text-muted hover:text-fg disabled:opacity-25">↓</button>
                    <button aria-label={`Remove ${item.exercise.name}`} onClick={onRemove} className="px-1.5 text-muted hover:text-danger">✕</button>
                </span>
            </div>
            <div className="mb-2 grid grid-cols-[4rem_auto_1fr] items-center gap-2">
                <input aria-label="Sets" inputMode="numeric" value={sets} onChange={(e) => setSets(e.target.value)} onBlur={save} className={`${SMALL} text-center`} />
                <span className="text-muted">×</span>
                <input aria-label="Reps" placeholder={item.exercise.tracking === 'time' ? 'e.g. 45 s' : 'reps, e.g. 8-12'} maxLength={16} value={reps} onChange={(e) => setReps(e.target.value)} onBlur={save} className={SMALL} />
            </div>
            <input aria-label="Coach note" placeholder="Coach's note (optional), e.g. rest 90 s" maxLength={255} value={note} onChange={(e) => setNote(e.target.value)} onBlur={save} className={`${SMALL} mb-2`} />
            <input aria-label="Coach video link" placeholder="Coach's video link (optional), https://…" inputMode="url" maxLength={255} value={video} onChange={(e) => setVideo(e.target.value)} onBlur={save} className={SMALL} />
            {err && <div className="mt-1 text-xs text-danger">{err}</div>}
        </li>
    );
}

function DayEditor({ day, open, onToggle, update, replacePlan }) {
    const [title, setTitle] = useState(day.title ?? '');
    const [notes, setNotes] = useState(day.notes ?? '');
    const [picking, setPicking] = useState(false);
    const [copying, setCopying] = useState(false);
    const [targets, setTargets] = useState([]);
    const [error, setError] = useState(null);

    const run = async (fn) => {
        setError(null);
        try {
            await fn();
        } catch (e) {
            setError(e.message || 'Something went wrong.');
        }
    };

    const saveDay = (field, value, current) =>
        value.trim() !== (current ?? '') &&
        run(async () => {
            const res = await api(`/plan-days/${day.id}`, { method: 'PATCH', body: { [field]: value.trim() || null } });
            update((d) => ({ ...d, title: res.day.title, notes: res.day.notes }));
        });

    const addExercise = (ex) =>
        run(async () => {
            const res = await api(`/plan-days/${day.id}/exercises`, { method: 'POST', body: { exercise_id: ex.id } });
            update((d) => ({ ...d, exercises: [...d.exercises, res.exercise] }));
            setPicking(false);
        });

    const move = (item, direction) => () =>
        run(async () => {
            const res = await api(`/plan-day-exercises/${item.id}/move`, { method: 'POST', body: { direction } });
            update((d) => ({ ...d, exercises: res.order.map((id) => d.exercises.find((e) => e.id === id)).filter(Boolean) }));
        });

    const remove = (item) => () =>
        run(async () => {
            await api(`/plan-day-exercises/${item.id}`, { method: 'DELETE' });
            update((d) => ({ ...d, exercises: d.exercises.filter((e) => e.id !== item.id) }));
        });

    const copy = () => {
        if (targets.length === 0) return;
        const names = targets.map((n) => WEEKDAYS[n - 1]).join(', ');
        if (!window.confirm(`Copy ${WEEKDAYS[day.weekday - 1]} to ${names}? Anything already on those days is replaced.`)) return;

        run(async () => {
            const res = await api(`/plan-days/${day.id}/copy`, { method: 'POST', body: { weekdays: targets } });
            replacePlan(res.plan);
            setCopying(false);
            setTargets([]);
        });
    };

    const n = day.exercises.length;

    return (
        <li className="rounded-3xl bg-surface p-5 shadow-sm shadow-black/5">
            <button className="flex w-full items-center justify-between text-left" onClick={onToggle} aria-expanded={open}>
                <div>
                    <div className="font-semibold text-fg">{WEEKDAYS[day.weekday - 1]}</div>
                    <div className="text-sm text-muted">{day.title || (n ? `${n} exercise${n === 1 ? '' : 's'}` : 'Rest day')}</div>
                </div>
                <span className="text-muted">{open ? '▾' : '▸'}</span>
            </button>

            {open && (
                <div className="mt-4 border-t border-line pt-4">
                    {error && <Notice tone="error">{error}</Notice>}

                    <Field label="Day name (optional)" placeholder="e.g. Push day" value={title} maxLength={80} onChange={(e) => setTitle(e.target.value)} onBlur={() => saveDay('title', title, day.title)} />

                    {n === 0 && !picking && <p className="mb-3 text-sm text-faint">No exercises: this is a rest day. Add exercises to make it a training day.</p>}

                    <ul className="mb-3 space-y-2">
                        {day.exercises.map((item, i) => (
                            <ExerciseRow
                                key={item.id}
                                item={item}
                                first={i === 0}
                                last={i === n - 1}
                                onSaved={(saved) => update((d) => ({ ...d, exercises: d.exercises.map((e) => (e.id === saved.id ? saved : e)) }))}
                                onMove={(dir) => move(item, dir)}
                                onRemove={remove(item)}
                            />
                        ))}
                    </ul>

                    {picking ? (
                        <ExercisePicker onPick={addExercise} onClose={() => setPicking(false)} />
                    ) : (
                        <Button variant="secondary" onClick={() => setPicking(true)} className="mb-4 w-full">
                            ＋ Add exercise
                        </Button>
                    )}

                    <label className="mb-4 block">
                        <span className="mb-1.5 block text-sm text-muted">Notes for this day (optional)</span>
                        <textarea
                            rows={2}
                            maxLength={2000}
                            value={notes}
                            placeholder="e.g. warm up 10 minutes, keep the weights light"
                            onChange={(e) => setNotes(e.target.value)}
                            onBlur={() => saveDay('notes', notes, day.notes)}
                            className="w-full rounded-xl border border-line bg-bg px-3.5 py-2.5 text-fg outline-none placeholder:text-faint focus:border-fg"
                        />
                    </label>

                    {n > 0 && !copying && (
                        <button className="text-sm text-fg underline" onClick={() => setCopying(true)}>
                            Same session on other days? Copy it
                        </button>
                    )}
                    {copying && (
                        <div className="rounded-xl border border-line bg-bg p-3">
                            <div className="mb-2 text-sm text-muted">Copy {WEEKDAYS[day.weekday - 1]} to:</div>
                            <div className="mb-3 flex flex-wrap gap-2">
                                {WEEKDAYS.map((name, i) => {
                                    const wd = i + 1;
                                    if (wd === day.weekday) return null;
                                    const on = targets.includes(wd);

                                    return (
                                        <button
                                            key={wd}
                                            onClick={() => setTargets(on ? targets.filter((t) => t !== wd) : [...targets, wd])}
                                            className={`rounded-full border px-3 py-1 text-sm ${on ? 'border-fg bg-accent text-accent-fg' : 'border-line text-muted'}`}
                                        >
                                            {name.slice(0, 3)}
                                        </button>
                                    );
                                })}
                            </div>
                            <div className="flex gap-2">
                                <Button onClick={copy} disabled={targets.length === 0} className="flex-1">
                                    Copy
                                </Button>
                                <Button variant="secondary" onClick={() => { setCopying(false); setTargets([]); }}>
                                    Cancel
                                </Button>
                            </div>
                        </div>
                    )}
                </div>
            )}
        </li>
    );
}

export default function PlanEditorPage() {
    const { id } = useParams();
    const navigate = useNavigate();

    const [plan, setPlan] = useState(null);
    const [form, setForm] = useState({ name: '', coach_name: '', start_date: '', weeks: '', notes: '' });
    const [loading, setLoading] = useState(Boolean(id));
    const [error, setError] = useState(null);
    const [fieldErrors, setFieldErrors] = useState({});
    const [saved, setSaved] = useState(false);
    const [busy, setBusy] = useState(false);
    const [openDay, setOpenDay] = useState(null);

    useEffect(() => {
        if (!id) return;

        api(`/plans/${id}`)
            .then((r) => {
                setPlan(r.plan);
                setForm({ name: r.plan.name, coach_name: r.plan.coach_name ?? '', start_date: r.plan.start_date ?? '', weeks: r.plan.weeks ?? '', notes: r.plan.notes ?? '' });
            })
            .catch((e) => setError(e.status === 404 ? 'Plan not found.' : e.message || 'Could not load the plan.'))
            .finally(() => setLoading(false));
    }, [id]);

    const set = (k) => (e) => {
        setSaved(false);
        setForm({ ...form, [k]: e.target.value });
    };

    async function save(e) {
        e.preventDefault();
        setBusy(true);
        setError(null);
        setFieldErrors({});

        const body = {
            name: form.name,
            coach_name: form.coach_name,
            notes: form.notes,
            start_date: form.start_date || null,
            weeks: form.weeks === '' ? null : Number(form.weeks),
        };

        try {
            if (id) {
                const res = await api(`/plans/${id}`, { method: 'PATCH', body });
                setPlan(res.plan);
                setSaved(true);
            } else {
                const res = await api('/plans', { method: 'POST', body });
                navigate(`/plan/${res.plan.id}/edit`, { replace: true });
            }
        } catch (err) {
            if (err instanceof ApiError && err.status === 422) setFieldErrors(err.errors);
            else setError(err.message || 'Could not save.');
        } finally {
            setBusy(false);
        }
    }

    const updateDay = (dayId, fn) => setPlan((p) => ({ ...p, days: p.days.map((d) => (d.id === dayId ? fn(d) : d)) }));
    const fe = (k) => fieldErrors[k]?.[0];
    const footer = <Link to="/plan" className="underline">← Back to my plan</Link>;

    if (loading) return <Screen title="Coach plan" footer={footer}><p className="text-muted">Loading…</p></Screen>;
    if (error && id && !plan) return <Screen title="Coach plan" footer={footer}><Notice tone="error">{error}</Notice></Screen>;

    return (
        <Screen title={id ? 'Edit plan' : 'New plan'} footer={footer}>
            {!id && <p className="mb-5 text-sm text-muted">Start with the basics. In the next step you add the days, one by one.</p>}
            {error && <Notice tone="error">{error}</Notice>}

            <form onSubmit={save}>
                <Field label="Plan name" placeholder="e.g. Coach Nimal: 8-week plan" value={form.name} maxLength={80} onChange={set('name')} required error={fe('name')} />
                <Field label="Coach's name (optional)" value={form.coach_name} maxLength={80} onChange={set('coach_name')} error={fe('coach_name')} />
                <div className="grid grid-cols-2 gap-3">
                    <Field label="Start date (optional)" type="date" value={form.start_date} onChange={set('start_date')} error={fe('start_date')} />
                    <Field label="Weeks (optional)" inputMode="numeric" placeholder="e.g. 8" value={form.weeks} onChange={set('weeks')} error={fe('weeks')} />
                </div>
                <label className="mb-4 block">
                    <span className="mb-1.5 block text-sm text-muted">Coach&apos;s notes (optional)</span>
                    <textarea
                        rows={3}
                        maxLength={4000}
                        value={form.notes}
                        onChange={set('notes')}
                        placeholder="Anything from your coach: diet advice, rules, goals…"
                        className="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-fg outline-none placeholder:text-faint focus:border-fg"
                    />
                    {fe('notes') && <span className="mt-1 block text-sm text-danger">{fe('notes')}</span>}
                </label>
                <Button type="submit" busy={busy} className="w-full">
                    {id ? 'Save details' : 'Create plan and add days'}
                </Button>
                {saved && <p className="mt-2 text-center text-sm text-muted">Saved ✓</p>}
            </form>

            {plan && (
                <section className="mt-8">
                    <h2 className="mb-1 text-lg font-semibold text-fg">Days</h2>
                    <p className="mb-4 text-sm text-muted">Open a day and add what your coach wants you to do. A day without exercises is a rest day.</p>

                    <ul className="space-y-3">
                        {plan.days.map((d) => (
                            <DayEditor
                                key={d.id}
                                day={d}
                                open={openDay === d.id}
                                onToggle={() => setOpenDay(openDay === d.id ? null : d.id)}
                                update={(fn) => updateDay(d.id, fn)}
                                replacePlan={(p) => setPlan((prev) => ({ ...prev, ...p }))}
                            />
                        ))}
                    </ul>

                    <Link to="/plan" className="mt-6 block rounded-full bg-accent px-5 py-3 text-center font-semibold text-accent-fg hover:opacity-90">
                        Done: see my week
                    </Link>
                </section>
            )}
        </Screen>
    );
}
