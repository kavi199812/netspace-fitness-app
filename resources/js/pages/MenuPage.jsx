import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { api } from '../api';
import { useAuth } from '../auth';
import { shortDate, todayStr } from '../dates';
import { Icon } from '../icons';
import { MODULES } from '../modules';
import { Button, Screen } from '../ui';

const CARD = 'flex min-h-32 flex-col rounded-3xl p-4';

// Static class names, so Tailwind can see them.
const TINT = { mint: 'bg-tint-mint', lilac: 'bg-tint-lilac', peach: 'bg-tint-peach' };

/** What the coach plan says for today, right where the customer lands, so nothing has to be remembered. */
function TodayCard({ today }) {
    const navigate = useNavigate();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);

    const { plan, progress, day, status, workout_id: workoutId, week } = today;
    const name = day?.title || (day ? `${day.weekday_name} workout` : '');

    async function start() {
        setBusy(true);
        setError(null);

        try {
            const res = await api('/workouts', { method: 'POST', body: { performed_on: todayStr(), plan_day_id: day.id } });
            navigate(`/workouts/${res.workout.id}`);
        } catch (e) {
            setError(e.message || 'Could not start the workout.');
            setBusy(false);
        }
    }

    let label = 'Today';
    let body = null;

    if (progress.state === 'not_started') {
        body = <p className="text-fg">Your plan starts on {shortDate(progress.starts_on)}.</p>;
    } else if (progress.state === 'finished') {
        body = <p className="text-fg">Your plan is finished. Time to plan the next one.</p>;
    } else if (status === 'rest') {
        label = 'Today · Rest day';
        body = <p className="text-muted">{day.notes || 'No training today. Rest, sleep and eat well.'}</p>;
    } else if (status === 'done') {
        label = 'Today · Done ✓';
        body = (
            <>
                <p className="text-fg">{name}: finished. Good work!</p>
                <Link to={`/workouts/${workoutId}`} className="mt-2 inline-block text-sm text-fg underline">
                    View workout
                </Link>
            </>
        );
    } else {
        body = (
            <>
                <p className="text-xl font-semibold text-fg">{name}</p>
                <p className="mb-3 text-sm text-muted">
                    {day.exercise_count} exercise{day.exercise_count === 1 ? '' : 's'}
                </p>
                {status === 'in_progress' ? (
                    <Link to={`/workouts/${workoutId}`} className="block rounded-full bg-accent px-5 py-2.5 text-center font-semibold text-accent-fg hover:opacity-90">
                        Continue workout
                    </Link>
                ) : (
                    <Button onClick={start} busy={busy} className="w-full">
                        Start today&apos;s workout
                    </Button>
                )}
            </>
        );
    }

    // The "now" card: mint green with dark ink in both themes, so the tokens are pinned inside it.
    return (
        <section
            className="mb-5 rounded-3xl bg-mint p-5 text-mint-fg [--accent-fg:#ffffff] [--accent:#16241a] [--fg:#16241a] [--muted:#41563f]"
            aria-label="Today's plan"
        >
            <div className="mb-1 text-xs font-medium uppercase tracking-wide text-muted">{label}</div>
            {body}
            {error && <p className="mt-2 text-sm text-danger">{error}</p>}
            <Link to="/plan" className="mt-3 block text-xs text-muted hover:text-fg">
                {plan.name}
                {week ? ` · this week ${week.done} of ${week.planned} sessions` : ''} ›
            </Link>
        </section>
    );
}

export default function MenuPage() {
    const { user, logout } = useAuth();
    // The shop owner sees only the management tools; customers see only the fitness modules.
    const modules = MODULES.filter((m) => !!m.adminOnly === !!user.is_admin);
    const [today, setToday] = useState(null);

    useEffect(() => {
        if (user.is_admin) return undefined; // no coach plan for the shop owner

        let cancelled = false;

        api(`/plan/today?today=${todayStr()}`)
            .then((r) => !cancelled && setToday(r))
            .catch(() => {}); // the menu works fine without it

        return () => {
            cancelled = true;
        };
    }, [user.is_admin]);

    return (
        <Screen
            title={`Hi, ${user.name.split(' ')[0]}`}
            footer={
                <button className="underline" onClick={logout}>
                    Sign out ({user.email})
                </button>
            }
        >
            <p className="mb-5 text-sm text-muted">
                {user.is_admin ? 'Shop owner: manage orders, customers and settings.' : `${user.scan_credits} AI scan credit${user.scan_credits === 1 ? '' : 's'} left`}
            </p>

            {today?.plan && <TodayCard today={today} />}

            <nav aria-label="Main menu" className="grid grid-cols-2 gap-3">
                {modules.map((m) =>
                    m.status === 'soon' ? (
                        <div key={m.key} className={`${CARD} border border-dashed border-line bg-surface/50 opacity-60`} aria-disabled="true">
                            <span className={`flex size-9 items-center justify-center rounded-2xl text-fg ${TINT[m.tint]}`}><Icon name={m.icon} size={17} /></span>
                            <span className="mt-2 font-semibold text-fg">{m.title}</span>
                            <span className="mt-1 text-xs text-muted">{m.description}</span>
                            <span className="mt-auto pt-2 text-xs font-medium text-warn">Coming soon</span>
                        </div>
                    ) : (
                        <Link key={m.key} to={m.path} className={`${CARD} bg-surface shadow-sm shadow-black/5 transition hover:shadow-md active:scale-[0.98]`}>
                            <span className={`flex size-9 items-center justify-center rounded-2xl text-fg ${TINT[m.tint]}`}><Icon name={m.icon} size={17} /></span>
                            <span className="mt-2 font-semibold text-fg">{m.title}</span>
                            <span className="mt-1 text-xs text-muted">{m.description}</span>
                        </Link>
                    ),
                )}
            </nav>
        </Screen>
    );
}
