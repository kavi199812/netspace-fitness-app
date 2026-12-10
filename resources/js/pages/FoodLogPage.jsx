import { useCallback, useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { api, ApiError } from '../api';
import { useAuth } from '../auth';
import { addDays, isDateStr, MEALS, prettyDate, todayStr, weekdayLetter } from '../dates';
import { ArrowButton, Notice, ProgressBar, Screen } from '../ui';
import { Icon } from '../icons';

// Soft bar track that reads on the pastel summary card in both themes.
const MEAL_TINT = { breakfast: 'bg-tint-peach', lunch: 'bg-tint-mint', dinner: 'bg-tint-lilac', snack: 'bg-tint-peach' };
const TRACK = 'bg-white/60 dark:bg-black/25';

function Macro({ label, value, goal, color }) {
    return (
        <div>
            <div className="mb-1 flex justify-between text-xs text-muted">
                <span>{label}</span>
                <span>
                    {Math.round(value)}
                    {goal ? ` / ${goal}` : ''} g
                </span>
            </div>
            <ProgressBar value={value} max={goal} color={color} track={TRACK} />
        </div>
    );
}

function WeekChart({ days, goal, selected, onSelect }) {
    const max = Math.max(goal || 0, ...days.map((d) => d.calories), 1);

    return (
        <div>
            <div className="relative flex h-16 items-end gap-2">
                {goal > 0 && (
                    <div className="pointer-events-none absolute left-0 right-0 border-t border-dashed border-faint" style={{ bottom: `${(goal / max) * 100}%` }} />
                )}
                {days.map((d) => (
                    <button
                        key={d.date}
                        onClick={() => onSelect(d.date)}
                        aria-label={`${prettyDate(d.date)}: ${d.calories} kcal`}
                        className="flex h-full flex-1 items-end"
                    >
                        <div
                            className={`w-full rounded-t ${d.date === selected ? 'bg-fg' : 'bg-fg/20'}`}
                            style={{ height: `${d.calories ? Math.max(6, (d.calories / max) * 100) : 0}%` }}
                        />
                    </button>
                ))}
            </div>
            <div className="mt-1 flex gap-2">
                {days.map((d) => (
                    <span key={d.date} className={`flex-1 text-center text-xs ${d.date === selected ? 'text-fg' : 'text-faint'}`}>
                        {weekdayLetter(d.date)}
                    </span>
                ))}
            </div>
        </div>
    );
}

export default function FoodLogPage() {
    const { user } = useAuth();
    const [params, setParams] = useSearchParams();
    const date = isDateStr(params.get('date')) ? params.get('date') : todayStr();

    const [log, setLog] = useState(null);
    const [week, setWeek] = useState(null);
    const [error, setError] = useState(null);

    const goTo = (d) => setParams(d === todayStr() ? {} : { date: d });

    const load = useCallback(async () => {
        try {
            const [day, summary] = await Promise.all([api(`/food-log?date=${date}`), api(`/food-log/summary?to=${date}&days=7`)]);
            setLog(day);
            setWeek(summary);
            setError(null);
        } catch (e) {
            setError(e instanceof ApiError ? e.message : 'Could not load your log.');
        }
    }, [date]);

    useEffect(() => {
        setLog(null);
        load();
    }, [load]);

    async function remove(entry) {
        if (!window.confirm(`Remove ${entry.name} from your log?`)) return;

        try {
            await api(`/food-log/${entry.id}`, { method: 'DELETE' });
            await load();
        } catch (e) {
            setError(e.message || 'Could not remove it.');
        }
    }

    const goals = log?.goals;
    const totals = log?.totals;
    const left = goals && totals ? goals.calories - totals.calories : null;
    const isToday = date === todayStr();

    return (
        <Screen
            title="Food log"
            footer={
                <div className="flex flex-wrap justify-center gap-x-6 gap-y-2">
                    <Link to="/" className="underline">← Main menu</Link>
                    <Link to="/goals" className="underline">Daily goals</Link>
                </div>
            }
        >
            <div className="mb-4 grid grid-cols-2 gap-3">
                <Link to="/scan" className="rounded-full bg-accent px-3 py-3 text-center font-semibold text-accent-fg hover:opacity-90">
                    <Icon name="scan" size={18} className="mr-2 inline align-[-0.25em]" />Scan a plate
                </Link>
                <Link to={`/add?date=${date}`} className="rounded-full bg-surface px-3 py-3 text-center font-semibold text-fg shadow-sm shadow-black/5 hover:shadow-md">
                    ＋ Add food
                </Link>
            </div>
            <p className="mb-4 text-center text-xs text-faint">
                {user.is_admin ? 'Admin: scans are free' : `${user.scan_credits} scan credit${user.scan_credits === 1 ? '' : 's'} left`}
            </p>

            <div className="mb-4 flex items-center justify-between">
                <ArrowButton direction="left" label="Previous day" onClick={() => goTo(addDays(date, -1))} />
                <div className="text-center">
                    <div className="font-semibold text-fg">{prettyDate(date)}</div>
                    {!isToday && (
                        <button className="text-xs text-fg underline" onClick={() => goTo(todayStr())}>
                            Back to today
                        </button>
                    )}
                </div>
                <ArrowButton direction="right" label="Next day" onClick={() => goTo(addDays(date, 1))} disabled={date >= addDays(todayStr(), 1)} />
            </div>

            {error && <Notice tone="error">{error}</Notice>}
            {!log && !error && <p className="text-muted">Loading…</p>}

            {log && (
                <>
                    <div className="mb-4 rounded-3xl bg-tint-lilac p-5">
                        <div className="flex items-end justify-between">
                            <div>
                                <span className="text-3xl font-bold text-fg">{totals.calories}</span>
                                <span className="text-muted">{goals ? ` / ${goals.calories} kcal` : ' kcal'}</span>
                            </div>
                            {left !== null && (
                                <div className={`text-sm ${left < 0 ? 'text-warn' : 'text-muted'}`}>
                                    {left >= 0 ? `${left} left` : `${-left} over`}
                                </div>
                            )}
                        </div>
                        {goals && (
                            <div className="mt-2">
                                <ProgressBar value={totals.calories} max={goals.calories} color="bg-fg" track={TRACK} />
                            </div>
                        )}
                        <div className="mt-4 space-y-3">
                            <Macro label="Protein" value={totals.protein_g} goal={goals?.protein_g} color="bg-brand" />
                            <Macro label="Carbs" value={totals.carbs_g} goal={goals?.carbs_g} color="bg-[#f2b544]" />
                            <Macro label="Fat" value={totals.fat_g} goal={goals?.fat_g} color="bg-[#62c96b]" />
                        </div>
                        {!goals && (
                            <Link to="/goals" className="mt-3 block text-sm text-fg underline">
                                Set your daily goals to see progress
                            </Link>
                        )}
                    </div>

                    {week && (
                        <div className="mb-4 rounded-3xl bg-tint-mint p-5">
                            <div className="mb-2 text-sm text-muted">Last 7 days (calories)</div>
                            <WeekChart days={week.days} goal={week.goal_calories} selected={date} onSelect={goTo} />
                        </div>
                    )}

                    {MEALS.map(([key, label]) => {
                        const items = log.entries.filter((e) => e.meal_type === key);
                        const kcal = items.reduce((s, e) => s + e.calories, 0);

                        return (
                            <section key={key} className="mb-4">
                                <div className="mb-1 flex items-center justify-between">
                                    <h2 className="flex items-center gap-2 font-semibold text-fg">
                                        <span className={`rounded-full px-3 py-0.5 text-sm ${MEAL_TINT[key]}`}>{label}</span>
                                        <span className="text-sm font-normal text-muted">{items.length ? `${kcal} kcal` : ''}</span>
                                    </h2>
                                    <Link to={`/add?date=${date}&meal=${key}`} className="text-sm text-fg underline">
                                        + Add
                                    </Link>
                                </div>
                                {items.length === 0 && <p className="text-sm text-faint">Nothing logged.</p>}
                                <ul className="space-y-2">
                                    {items.map((e) => (
                                        <li key={e.id} className="flex items-center justify-between rounded-2xl bg-surface px-4 py-3 shadow-sm shadow-black/5">
                                            <div>
                                                <div className="text-fg">{e.name}</div>
                                                <div className="text-xs text-muted">
                                                    {e.portion_grams ? `${e.portion_grams} g · ` : ''}
                                                    {e.calories} kcal · P {e.protein_g} · C {e.carbs_g} · F {e.fat_g}
                                                    {e.source === 'scan' ? ' · scanned' : e.source === 'ai' ? ' · AI' : ''}
                                                </div>
                                            </div>
                                            <button aria-label={`Remove ${e.name}`} className="px-2 text-muted hover:text-danger" onClick={() => remove(e)}>
                                                ✕
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        );
                    })}
                </>
            )}
        </Screen>
    );
}
