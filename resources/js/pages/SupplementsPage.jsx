import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, ApiError } from '../api';
import { shortDate } from '../dates';
import { Icon } from '../icons';
import { Button, Field, Notice, Screen } from '../ui';
import { formatHeight, formatWeight, useUnits } from '../units';

const SEXES = [
    ['male', 'Male'],
    ['female', 'Female'],
];

const GOALS = [
    ['muscle', 'Build muscle'],
    ['lose', 'Lose weight'],
    ['endurance', 'Endurance'],
    ['recovery', 'Recovery & joints'],
    ['fit', 'General health'],
];

const LEVELS = [
    ['beginner', 'Beginner'],
    ['intermediate', 'Intermediate'],
    ['advanced', 'Advanced'],
];

const DIETS = [
    ['omnivore', 'Omnivore'],
    ['vegetarian', 'Vegetarian'],
    ['vegan', 'Vegan'],
    ['pescatarian', 'Pescatarian'],
    ['halal', 'Halal'],
    ['keto', 'Low-carb / Keto'],
];

const BUDGETS = [
    ['budget', 'Budget'],
    ['moderate', 'Moderate'],
    ['premium', 'Premium'],
];

const CAFFEINE = [
    ['none', 'No caffeine'],
    ['low', 'Low'],
    ['normal', 'Normal'],
];

const LEVEL_LABEL = Object.fromEntries(LEVELS);
const GOAL_LABEL = Object.fromEntries(GOALS);
const DIET_LABEL = Object.fromEntries(DIETS);
const BUDGET_LABEL = Object.fromEntries(BUDGETS);

const PRIORITY_STYLE = {
    essential: 'bg-mint text-mint-fg',
    helpful: 'bg-brand text-brand-fg',
    optional: 'bg-surface-2 text-muted',
};

const PRIORITY_LABEL = {
    essential: 'Essential',
    helpful: 'Helpful',
    optional: 'Optional',
};

/** Safe search URL builder for trusted global supplement stores (never trusts raw URLs from an LLM). */
function storeSearchUrl(store, query) {
    const q = encodeURIComponent(query || '');

    switch (store) {
        case 'iHerb':
            return `https://www.iherb.com/search?kw=${q}`;
        case 'Amazon':
            return `https://www.amazon.com/s?k=${q}`;
        case 'Bodybuilding.com':
            return `https://www.bodybuilding.com/search?q=${q}`;
        case 'Myprotein':
            return `https://www.myprotein.com/elysium.search?search=${q}`;
        case 'GNC':
            return `https://www.gnc.com/search?q=${q}`;
        default:
            return `https://www.google.com/search?q=${encodeURIComponent(`${query || ''} official site`)}`;
    }
}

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

function MultiChoice({ label, options, values, onChange, error }) {
    function toggle(key) {
        if (values.includes(key)) {
            onChange(values.filter((v) => v !== key));
        } else {
            onChange([...values, key]);
        }
    }

    return (
        <fieldset className="mb-4">
            <legend className="mb-1.5 text-sm text-muted">{label}</legend>
            <div className="flex flex-wrap gap-2">
                {options.map(([key, text]) => {
                    const selected = values.includes(key);

                    return (
                        <button
                            key={key}
                            type="button"
                            aria-pressed={selected}
                            onClick={() => toggle(key)}
                            className={`rounded-full px-3.5 py-2 text-sm font-semibold transition ${
                                selected ? 'bg-accent text-accent-fg' : 'bg-surface text-fg ring-1 ring-line hover:bg-surface-2'
                            }`}
                        >
                            {selected ? `✓ ${text}` : text}
                        </button>
                    );
                })}
            </div>
            {error && <p className="mt-1 text-sm text-danger">{error}</p>}
        </fieldset>
    );
}

const Card = ({ tint = 'bg-surface shadow-sm shadow-black/5', title, children }) => (
    <section className={`mb-4 rounded-3xl p-5 ${tint}`}>
        {title && <h2 className="mb-3 font-semibold text-fg">{title}</h2>}
        {children}
    </section>
);

const str = (v) => (v == null ? '' : String(v));

function SupplementCard({ item }) {
    const badgeStyle = PRIORITY_STYLE[item.priority] || PRIORITY_STYLE.helpful;
    const badgeLabel = PRIORITY_LABEL[item.priority] || 'Helpful';

    return (
        <li className="rounded-3xl bg-surface p-5 shadow-sm shadow-black/5">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <div className="text-xs font-medium uppercase tracking-wide text-muted">{item.category}</div>
                    <h3 className="mt-0.5 text-lg font-bold text-fg">{item.name}</h3>
                </div>
                <span className={`rounded-full px-3 py-1 text-xs font-semibold ${badgeStyle}`}>{badgeLabel}</span>
            </div>

            {item.why_for_you && <p className="mt-2.5 text-sm text-fg">{item.why_for_you}</p>}

            <div className="mt-4 grid grid-cols-1 gap-2 rounded-2xl bg-surface-2 p-3.5 text-sm sm:grid-cols-2">
                <div>
                    <div className="text-xs font-medium text-muted">Dosage</div>
                    <div className="mt-0.5 font-semibold text-fg">{item.dosage || 'Follow label'}</div>
                </div>
                <div>
                    <div className="text-xs font-medium text-muted">When to take</div>
                    <div className="mt-0.5 font-semibold text-fg">{item.timing || 'Daily'}</div>
                </div>
            </div>

            {item.top_brands?.length > 0 && (
                <div className="mt-4">
                    <div className="mb-1.5 text-xs font-medium text-muted">Top global brands</div>
                    <div className="flex flex-wrap gap-1.5">
                        {item.top_brands.map((brand) => (
                            <span key={brand} className="rounded-full bg-tint-lilac px-3 py-1 text-xs font-semibold text-fg">
                                {brand}
                            </span>
                        ))}
                    </div>
                </div>
            )}

            {item.what_to_look_for && (
                <p className="mt-3 text-xs text-muted">
                    <span className="font-semibold text-fg">What to check: </span>
                    {item.what_to_look_for}
                </p>
            )}

            {item.cautions && (
                <p className="mt-2 text-xs text-warn">
                    <span className="font-semibold">Note: </span>
                    {item.cautions}
                </p>
            )}

            {item.where_to_buy?.length > 0 && (
                <div className="mt-4 border-t border-line pt-3.5">
                    <div className="mb-2 text-xs font-medium text-muted">Where to buy (global stores)</div>
                    <div className="space-y-2">
                        {item.where_to_buy.map((shop, idx) => (
                            <a
                                key={`${shop.store}-${idx}`}
                                href={storeSearchUrl(shop.store, shop.search_query)}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="flex items-center justify-between gap-3 rounded-2xl bg-surface-2 px-3.5 py-2.5 transition hover:opacity-90"
                            >
                                <div className="min-w-0">
                                    <div className="text-sm font-semibold text-fg">{shop.store}</div>
                                    {shop.note && <div className="truncate text-xs text-muted">{shop.note}</div>}
                                </div>
                                <span className="shrink-0 rounded-full bg-accent px-3 py-1 text-xs font-semibold text-accent-fg">
                                    Shop ↗
                                </span>
                            </a>
                        ))}
                    </div>
                </div>
            )}
        </li>
    );
}

const QUICK_QUESTIONS = [
    'Can I take all of these together?',
    'Which one should I buy first?',
    'Any side effects to watch for?',
];

function StackQuestionBox({ guideId }) {
    const [messages, setMessages] = useState([]);
    const [question, setQuestion] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);

    async function send(text) {
        const q = (text ?? question).trim();
        if (!q || busy) return;

        const history = messages.slice(-6);
        setMessages((prev) => [...prev, { role: 'user', content: q }]);
        setQuestion('');
        setBusy(true);
        setError(null);

        try {
            const res = await api(`/supplement-guides/${guideId}/ask`, {
                method: 'POST',
                body: { question: q, history },
            });
            setMessages((prev) => [...prev, { role: 'assistant', content: res.answer }]);
        } catch (err) {
            setMessages((prev) => prev.slice(0, -1));
            setQuestion(q);
            setError(err instanceof ApiError ? err.message : 'Could not get an answer. Please try again.');
        } finally {
            setBusy(false);
        }
    }

    function onSubmit(e) {
        e.preventDefault();
        send();
    }

    return (
        <section className="mb-4 rounded-3xl bg-surface p-5 shadow-sm shadow-black/5">
            <h2 className="font-semibold text-fg">Have a question about this stack?</h2>
            <p className="mt-0.5 text-xs text-muted">
                Ask about timing, mixing, alternatives, or brands.
            </p>

            {messages.length === 0 && (
                <div className="mt-3 flex flex-wrap gap-1.5">
                    {QUICK_QUESTIONS.map((q) => (
                        <button
                            key={q}
                            type="button"
                            disabled={busy}
                            onClick={() => send(q)}
                            className="rounded-full bg-surface-2 px-3 py-1.5 text-xs font-medium text-fg transition hover:bg-line disabled:opacity-50"
                        >
                            {q}
                        </button>
                    ))}
                </div>
            )}

            {messages.length > 0 && (
                <div className="mt-3 space-y-2.5">
                    {messages.map((m, idx) => (
                        <div
                            key={idx}
                            className={`whitespace-pre-line rounded-2xl px-3.5 py-2.5 text-sm ${
                                m.role === 'user'
                                    ? 'ml-8 bg-accent text-accent-fg'
                                    : 'mr-4 bg-surface-2 text-fg'
                            }`}
                        >
                            {m.content}
                        </div>
                    ))}
                    {busy && (
                        <div className="mr-4 rounded-2xl bg-surface-2 px-3.5 py-2.5 text-sm text-muted">
                            Thinking…
                        </div>
                    )}
                </div>
            )}

            {error && <p className="mt-2 text-xs text-danger">{error}</p>}

            <form onSubmit={onSubmit} className="mt-3 flex items-center gap-2">
                <input
                    type="text"
                    maxLength={500}
                    value={question}
                    onChange={(e) => setQuestion(e.target.value)}
                    placeholder="Ask anything about these supplements…"
                    className="min-w-0 flex-1 rounded-full bg-surface-2 px-4 py-2.5 text-sm text-fg ring-1 ring-line outline-none placeholder:text-faint focus:ring-2 focus:ring-brand"
                />
                <button
                    type="submit"
                    disabled={busy || !question.trim()}
                    aria-label="Send question"
                    className="flex size-10 shrink-0 items-center justify-center rounded-full bg-accent text-accent-fg transition hover:opacity-90 disabled:opacity-40"
                >
                    <Icon name="send" size={18} />
                </button>
            </form>
        </section>
    );
}

function GuideView({ guide, onNew }) {
    const inputs = guide.inputs || {};

    return (
        <>
            <div className="mb-4 rounded-3xl bg-mint p-5 text-mint-fg [--fg:#16241a] [--muted:#41563f]">
                <div className="mb-1 text-xs font-medium uppercase tracking-wide text-muted">Personalized stack</div>
                <h2 className="text-2xl font-bold text-fg">{guide.title}</h2>
                <p className="mt-2 text-sm text-fg">{guide.summary}</p>
                <div className="mt-3 flex flex-wrap gap-1.5 text-xs font-medium">
                    {(inputs.goals?.length ? inputs.goals : inputs.goal ? [inputs.goal] : []).map((g) => (
                        <span key={g} className="rounded-full bg-black/10 px-2.5 py-1 text-fg">
                            {GOAL_LABEL[g] || g}
                        </span>
                    ))}
                    {inputs.diet && <span className="rounded-full bg-black/10 px-2.5 py-1 text-fg">{DIET_LABEL[inputs.diet] || inputs.diet}</span>}
                    {inputs.budget && <span className="rounded-full bg-black/10 px-2.5 py-1 text-fg">{BUDGET_LABEL[inputs.budget] || inputs.budget}</span>}
                    {inputs.training_days != null && <span className="rounded-full bg-black/10 px-2.5 py-1 text-fg">{inputs.training_days} days/wk</span>}
                </div>
            </div>

            {guide.food_first_note && (
                <Card tint="bg-tint-mint" title="Food comes first">
                    <p className="text-sm text-fg">{guide.food_first_note}</p>
                </Card>
            )}

            <h2 className="mb-3 mt-5 text-lg font-semibold text-fg">Recommended for you</h2>
            <ul className="mb-5 space-y-3.5">
                {(guide.supplements || []).map((item, i) => (
                    <SupplementCard key={`${item.name}-${i}`} item={item} />
                ))}
            </ul>

            {guide.avoid?.length > 0 && (
                <Card tint="bg-tint-peach" title="What you can skip">
                    <ul className="list-disc space-y-1.5 pl-5 text-sm text-fg marker:text-muted">
                        {guide.avoid.map((tip, i) => <li key={i}>{tip}</li>)}
                    </ul>
                </Card>
            )}

            {guide.buying_tips?.length > 0 && (
                <Card tint="bg-tint-lilac" title="Global buying tips">
                    <ul className="list-disc space-y-1.5 pl-5 text-sm text-fg marker:text-muted">
                        {guide.buying_tips.map((tip, i) => <li key={i}>{tip}</li>)}
                    </ul>
                </Card>
            )}

            {guide.safety_disclaimer && (
                <Notice tone="warn">
                    <div className="mb-1 font-semibold">Health note</div>
                    <p>{guide.safety_disclaimer}</p>
                </Notice>
            )}

            <StackQuestionBox key={guide.id} guideId={guide.id} />

            <Button onClick={onNew} className="mt-2 w-full">
                Create a new supplement guide
            </Button>
        </>
    );
}

export default function SupplementsPage() {
    const { weightUnit, heightUnit } = useUnits();
    const [loading, setLoading] = useState(true);
    const [guides, setGuides] = useState([]);
    const [remaining, setRemaining] = useState(null);
    const [profileSummary, setProfileSummary] = useState(null);
    const [activeGuide, setActiveGuide] = useState(null);
    const [busy, setBusy] = useState(false);
    const [openingId, setOpeningId] = useState(null);
    const [error, setError] = useState(null);
    const [consent, setConsent] = useState(false);

    const [form, setForm] = useState({
        goals: ['muscle'],
        training_days: '3',
        diet: 'omnivore',
        budget: 'moderate',
        caffeine: 'normal',
        allergies: '',
    });

    useEffect(() => {
        let cancelled = false;

        api('/supplement-guides')
            .then((data) => {
                if (cancelled) return;
                setGuides(data.guides || []);
                setRemaining(data.remaining_today);

                const p = data.prefill || {};
                setProfileSummary({
                    sex: p.sex ?? null,
                    age: p.age ?? null,
                    height_cm: p.height_cm ?? null,
                    weight_kg: p.weight_kg ?? null,
                    goal: p.goal ?? null,
                    level: p.level ?? null,
                    health_notes: p.health_notes ?? null,
                });
                const initialGoals = Array.isArray(p.goals) && p.goals.length > 0
                    ? p.goals
                    : p.goal
                        ? [p.goal]
                        : ['muscle'];
                setForm({
                    goals: initialGoals,
                    training_days: str(p.training_days ?? 3),
                    diet: p.diet ?? 'omnivore',
                    budget: p.budget ?? 'moderate',
                    caffeine: p.caffeine ?? 'normal',
                    allergies: p.allergies ?? '',
                });
            })
            .catch((e) => !cancelled && setError(e instanceof ApiError ? e : new ApiError('Could not load supplement guide.', 0)))
            .finally(() => !cancelled && setLoading(false));

        return () => {
            cancelled = true;
        };
    }, []);

    const set = (key) => (value) => setForm((f) => ({ ...f, [key]: value }));
    const typed = (key) => (e) => set(key)(e.target.value);
    const fieldError = (key) => error?.errors?.[key]?.[0];
    const num = (v) => (v.trim() === '' ? null : Number(v.replace(',', '.')));

    const hasSavedProfile =
        profileSummary?.sex && profileSummary?.age != null && profileSummary?.height_cm != null && profileSummary?.weight_kg != null && profileSummary?.level;

    const complete =
        hasSavedProfile &&
        form.goals.length > 0 &&
        form.training_days !== '' &&
        form.diet &&
        form.budget &&
        form.caffeine &&
        consent;

    async function submit(e) {
        e.preventDefault();
        setBusy(true);
        setError(null);

        try {
            const data = await api('/supplement-guides', {
                method: 'POST',
                body: {
                    goals: form.goals,
                    goal: form.goals[0],
                    training_days: num(form.training_days),
                    diet: form.diet,
                    budget: form.budget,
                    caffeine: form.caffeine,
                    allergies: form.allergies.trim() || null,
                    consent,
                },
            });

            setActiveGuide(data.guide);
            setRemaining(data.remaining_today);
            setGuides((prev) => [
                {
                    id: data.guide.id,
                    title: data.guide.title,
                    goal: data.guide.inputs?.goal ?? null,
                    supplement_count: data.guide.supplements?.length ?? 0,
                    created_at: data.guide.created_at,
                },
                ...prev.filter((g) => g.id !== data.guide.id),
            ]);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } catch (err) {
            setError(err instanceof ApiError ? err : new ApiError('Something went wrong. Please try again.', 0));
        } finally {
            setBusy(false);
        }
    }

    async function openSaved(id) {
        setOpeningId(id);
        setError(null);

        try {
            const data = await api(`/supplement-guides/${id}`);
            setActiveGuide(data.guide);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } catch (err) {
            setError(err instanceof ApiError ? err : new ApiError('Could not open that guide.', 0));
        } finally {
            setOpeningId(null);
        }
    }

    async function deleteSaved(e, id) {
        e.stopPropagation();

        try {
            await api(`/supplement-guides/${id}`, { method: 'DELETE' });
            setGuides((prev) => prev.filter((g) => g.id !== id));
        } catch (err) {
            setError(err instanceof ApiError ? err : new ApiError('Could not delete that guide.', 0));
        }
    }

    return (
        <Screen title="Supplement guide">
            <div className="mb-4">
                {activeGuide ? (
                    <button
                        type="button"
                        onClick={() => setActiveGuide(null)}
                        className="inline-flex items-center gap-1 text-sm font-medium text-muted hover:text-fg"
                    >
                        ← Back to form
                    </button>
                ) : (
                    <Link to="/" className="inline-flex items-center gap-1 text-sm font-medium text-muted hover:text-fg">
                        ← Home
                    </Link>
                )}
            </div>
            {loading ? (
                <p className="text-muted">Loading…</p>
            ) : activeGuide ? (
                <GuideView guide={activeGuide} onNew={() => setActiveGuide(null)} />
            ) : (
                <>
                    <div className="mb-4 rounded-3xl bg-tint-lilac p-5">
                        <h2 className="text-lg font-semibold text-fg">Find the best supplements for you</h2>
                        <p className="mt-1 text-sm text-muted">
                            We&apos;ll use your saved profile automatically — just answer a few quick supplement questions.
                        </p>
                        {remaining !== null && (
                            <p className="mt-2.5 text-xs font-semibold text-fg">
                                {remaining} free guide{remaining === 1 ? '' : 's'} left today
                            </p>
                        )}
                    </div>

                    {hasSavedProfile ? (
                        <div className="mb-5 flex items-center justify-between gap-3 rounded-3xl bg-surface p-4 shadow-sm shadow-black/5">
                            <div className="min-w-0">
                                <div className="text-xs font-medium uppercase tracking-wide text-muted">Using your profile</div>
                                <div className="mt-1 text-sm font-semibold text-fg">
                                    {profileSummary.sex === 'male' ? 'Male' : 'Female'} · {profileSummary.age} yrs · {formatHeight(profileSummary.height_cm, heightUnit)} · {formatWeight(profileSummary.weight_kg, weightUnit)}
                                </div>
                                <div className="mt-0.5 text-xs text-muted">
                                    {LEVEL_LABEL[profileSummary.level] || profileSummary.level}
                                    {profileSummary.health_notes ? ` · Health notes included` : ''}
                                </div>
                            </div>
                            <Link to="/profile" className="shrink-0 rounded-full bg-surface-2 px-3 py-1.5 text-xs font-semibold text-fg hover:bg-line">
                                Edit ›
                            </Link>
                        </div>
                    ) : (
                        <Notice tone="warn">
                            Please complete your <Link to="/profile" className="font-semibold underline">profile details</Link> first so we can personalize your supplement stack.
                        </Notice>
                    )}

                    <form onSubmit={submit} noValidate>
                        <MultiChoice
                            label="Supplement focus (select one or more)"
                            options={GOALS}
                            values={form.goals}
                            onChange={set('goals')}
                            error={fieldError('goals') || fieldError('goal')}
                        />

                        <Field
                            label="Training days per week (0–7)"
                            inputMode="numeric"
                            value={form.training_days}
                            onChange={typed('training_days')}
                            error={fieldError('training_days')}
                            placeholder="e.g. 4"
                        />

                        <Choice label="Diet preference" options={DIETS} value={form.diet} onChange={set('diet')} error={fieldError('diet')} />
                        <Choice label="Monthly supplement budget" options={BUDGETS} value={form.budget} onChange={set('budget')} error={fieldError('budget')} />
                        <Choice label="Caffeine tolerance" options={CAFFEINE} value={form.caffeine} onChange={set('caffeine')} error={fieldError('caffeine')} />

                        <Field
                            label="Allergies or restrictions (optional)"
                            value={form.allergies}
                            onChange={typed('allergies')}
                            error={fieldError('allergies')}
                            placeholder="e.g. lactose, soy, shellfish, nuts"
                        />

                        <label className="mb-5 flex items-start gap-3 rounded-2xl bg-surface p-4 text-sm text-fg shadow-sm shadow-black/5">
                            <input
                                type="checkbox"
                                checked={consent}
                                onChange={(e) => setConsent(e.target.checked)}
                                className="mt-0.5 size-4 accent-brand"
                            />
                            <span>
                                I understand this is general fitness guidance (not medical advice) and consent to sending these details to the AI.
                            </span>
                        </label>

                        {error && !Object.keys(error.errors || {}).length && (
                            <div className="mb-4">
                                <Notice tone="error">{error.message}</Notice>
                            </div>
                        )}

                        <Button type="submit" busy={busy} disabled={!complete || remaining === 0} className="w-full">
                            {busy ? 'Building your supplement stack…' : 'Get my supplement guide'}
                        </Button>
                    </form>

                    {guides.length > 0 && (
                        <section className="mt-8">
                            <h2 className="mb-3 text-base font-semibold text-fg">Saved guides</h2>
                            <ul className="space-y-2.5">
                                {guides.map((g) => (
                                    <li key={g.id}>
                                        <div
                                            role="button"
                                            tabIndex={0}
                                            onClick={() => openSaved(g.id)}
                                            onKeyDown={(e) => e.key === 'Enter' && openSaved(g.id)}
                                            className="flex cursor-pointer items-center justify-between gap-3 rounded-3xl bg-surface p-4 shadow-sm shadow-black/5 transition hover:shadow-md"
                                        >
                                            <div className="min-w-0">
                                                <div className="truncate font-semibold text-fg">{g.title}</div>
                                                <div className="mt-0.5 text-xs text-muted">
                                                    {g.supplement_count} supplement{g.supplement_count === 1 ? '' : 's'} · {shortDate(g.created_at.slice(0, 10))}
                                                </div>
                                            </div>
                                            <div className="flex shrink-0 items-center gap-2">
                                                {openingId === g.id ? (
                                                    <span className="text-xs text-muted">Opening…</span>
                                                ) : (
                                                    <button
                                                        type="button"
                                                        onClick={(e) => deleteSaved(e, g.id)}
                                                        aria-label={`Delete ${g.title}`}
                                                        className="rounded-full px-2.5 py-1 text-xs font-medium text-muted hover:bg-surface-2 hover:text-danger"
                                                    >
                                                        Delete
                                                    </button>
                                                )}
                                            </div>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                </>
            )}
        </Screen>
    );
}
