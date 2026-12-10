import { useEffect, useRef, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { api, ApiError } from '../api';
import { useAuth } from '../auth';
import { defaultMeal, isDateStr, MEALS, prettyDate, todayStr } from '../dates';
import { Icon } from '../icons';
import { compressImage } from '../image';
import { CARD_TINTS, CONFIDENCE_STYLE, round, scaled, sumRows, toRow } from '../nutrition';
import { Button, Field, Notice, Screen, Select } from '../ui';

const num = (v) => (v.trim() === '' ? null : Number(v.replace(',', '.')));

const SMALL_INPUT =
    'w-full rounded-2xl bg-surface px-4 py-3 text-base text-fg ring-1 ring-line outline-none transition placeholder:text-faint focus:ring-2 focus:ring-brand';

let nextId = 1;
const emptyFood = () => ({ id: nextId++, name: '', grams: '' });

function MealSelect({ meal, setMeal }) {
    return (
        <Select label="Meal" value={meal} onChange={(e) => setMeal(e.target.value)}>
            {MEALS.map(([k, label]) => (
                <option key={k} value={k}>
                    {label}
                </option>
            ))}
        </Select>
    );
}

/** What the AI worked out, one pastel card per food. Used by both "AI calculate" and "Scan". */
function ResultView({ result, date, meal, onSaved, onChangeFoods }) {
    const [rows, setRows] = useState(() => result.items.map(toRow));
    const [error, setError] = useState(null);
    const [saving, setSaving] = useState(false);

    const shown = rows.map(scaled);
    const totals = sumRows(shown);

    const setGrams = (index, value) =>
        setRows(rows.map((r, i) => (i === index ? { ...r, grams: Math.max(0, Math.min(5000, Number(value) || 0)) } : r)));

    async function save() {
        setSaving(true);
        setError(null);

        try {
            await api(`/scans/${result.id}`, { method: 'PATCH', body: { items: shown, eaten_on: date, meal_type: meal } });
            onSaved();
        } catch (err) {
            setError(err.message || 'Could not save.');
            setSaving(false);
        }
    }

    return (
        <>
            {error && <Notice tone="error">{error}</Notice>}

            <div className="mb-4 rounded-3xl bg-mint p-5 text-mint-fg">
                <div className="text-sm opacity-70">Total</div>
                <div className="text-3xl font-bold">{Math.round(totals.calories)} kcal</div>
                <div className="mt-1 text-sm opacity-70">
                    Protein {round(totals.protein_g, 1)} g · Carbs {round(totals.carbs_g, 1)} g · Fat {round(totals.fat_g, 1)} g
                </div>
            </div>

            <ul className="mb-4 space-y-3">
                {rows.map((r, index) => (
                    <li key={index} className={`rounded-3xl p-5 ${CARD_TINTS[index % CARD_TINTS.length]}`}>
                        <div className="flex items-start justify-between gap-2">
                            <div className="text-lg font-semibold text-fg">{r.name}</div>
                            <div className="flex items-center gap-2">
                                <span className={`rounded-full px-2 py-0.5 text-xs ${CONFIDENCE_STYLE[r.confidence]}`}>{r.confidence}</span>
                                <button aria-label={`Remove ${r.name}`} className="text-muted hover:text-danger" onClick={() => setRows(rows.filter((_, i) => i !== index))}>
                                    ✕
                                </button>
                            </div>
                        </div>
                        <div className="mt-3 flex items-center gap-2 text-sm text-muted">
                            <input
                                type="number"
                                inputMode="decimal"
                                min="0"
                                max="5000"
                                value={r.grams}
                                onChange={(e) => setGrams(index, e.target.value)}
                                className="w-24 rounded-xl bg-surface px-3 py-1.5 text-fg ring-1 ring-line outline-none focus:ring-2 focus:ring-brand"
                                aria-label={`Grams of ${r.name}`}
                            />
                            <span>g</span>
                        </div>
                        <div className="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm text-fg">
                            <span className="font-semibold">{shown[index].calories} kcal</span>
                            <span className="text-muted">P {shown[index].protein_g} g</span>
                            <span className="text-muted">C {shown[index].carbs_g} g</span>
                            <span className="text-muted">F {shown[index].fat_g} g</span>
                        </div>
                    </li>
                ))}
            </ul>

            {rows.length === 0 && <Notice tone="warn">All foods removed. Go back to add some.</Notice>}
            {result.notes && <p className="mb-4 text-sm text-muted">{result.notes}</p>}
            <p className="mb-4 text-xs text-faint">AI estimates are approximate. Change the grams if a portion is not right. Not medical or dietary advice.</p>

            <Button onClick={save} busy={saving} disabled={rows.length === 0} className="w-full">
                Add to my log
            </Button>
            <Button variant="secondary" onClick={() => onChangeFoods(rows)} className="mt-3 w-full">
                ← Change foods
            </Button>
        </>
    );
}

/**
 * Rice, Chicken, Eggs...: one row each, with the weight. The AI works out each food's nutrition.
 * At the bottom, "Scan a plate" fills the list with the foods it sees in a photo: the customer
 * then only types how much of each they ate (a scale is far more accurate than a guess).
 */
function TypeForm({ initialFoods, meal, setMeal, onResult }) {
    const { user, setUser } = useAuth();
    const cameraRef = useRef(null);
    const galleryRef = useRef(null);
    const [foods, setFoods] = useState(initialFoods?.length ? initialFoods : []);
    const [busy, setBusy] = useState(null); // null | 'calculating' | 'scanning'
    const [preview, setPreview] = useState(null);
    const [scanned, setScanned] = useState(false);
    const [error, setError] = useState(null);

    useEffect(() => () => preview && URL.revokeObjectURL(preview), [preview]);

    const setFood = (id, key, value) => setFoods(foods.map((f) => (f.id === id ? { ...f, [key]: value } : f)));
    const removeFood = (id) => setFoods(foods.filter((f) => f.id !== id));
    const ready = foods.length > 0 && foods.every((f) => f.name.trim() !== '' && Number(f.grams) > 0);
    const noCredits = !user.is_admin && user.scan_credits < 1;

    async function calculate(e) {
        e.preventDefault();
        setBusy('calculating');
        setError(null);

        try {
            const data = await api('/meal-estimates', {
                method: 'POST',
                body: { foods: foods.map((f) => ({ name: f.name.trim(), grams: Number(f.grams) })) },
            });
            onResult({ id: data.scan.id, items: data.scan.result.items, notes: data.scan.result.notes });
        } catch (err) {
            setError(err instanceof ApiError ? err.message : 'Something went wrong.');
            setBusy(null);
        }
    }

    async function onPick(e) {
        const file = e.target.files?.[0];
        e.target.value = ''; // allow picking the same photo again
        if (!file) return;

        setError(null);
        setBusy('scanning');
        setPreview(URL.createObjectURL(file));

        try {
            const blob = await compressImage(file);
            const form = new FormData();
            form.append('image', blob, 'plate.jpg');

            const data = await api('/scans', { method: 'POST', body: form });
            setUser({ ...user, scan_credits: data.scan_credits });

            // Keep what the customer already typed, add the foods the photo found (names only: they enter the weights).
            const typed = foods.filter((f) => f.name.trim() !== '' || f.grams !== '');
            const have = new Set(typed.map((f) => f.name.trim().toLowerCase()));
            const found = data.scan.result.items
                .filter((i) => !have.has(i.name.trim().toLowerCase()))
                .map((i) => ({ id: nextId++, name: i.name, grams: '', hint: Math.round(i.portion_grams) }));

            setFoods([...typed, ...found].slice(0, 10));
            setScanned(true);
        } catch (err) {
            if (err instanceof ApiError && err.status === 402) setUser({ ...user, scan_credits: 0 });
            setError(err.message || 'Something went wrong.');
        } finally {
            setBusy(null);
            setPreview(null);
        }
    }

    if (busy === 'calculating') return <p className="animate-pulse py-10 text-center text-muted">Calculating nutrition…</p>;

    if (busy === 'scanning') {
        return (
            <div className="text-center">
                {preview && <img src={preview} alt="Your meal" className="mx-auto mb-4 max-h-64 rounded-3xl object-cover" />}
                <p className="animate-pulse text-muted">Finding the foods on your plate…</p>
            </div>
        );
    }

    const hasFoods = foods.length > 0;

    return (
        <form onSubmit={calculate} className="space-y-4">
            {error && <Notice tone="error">{error}</Notice>}

            <Step n={1} title="Choose the meal" done>
                <div className="flex flex-wrap gap-2">
                    {MEALS.map(([k, label]) => (
                        <button
                            key={k}
                            type="button"
                            aria-pressed={meal === k}
                            onClick={() => setMeal(k)}
                            className={`rounded-full px-4 py-2 text-sm font-semibold transition ${
                                meal === k ? 'bg-accent text-accent-fg' : 'bg-surface-2 text-fg hover:bg-line'
                            }`}
                        >
                            {label}
                        </button>
                    ))}
                </div>
            </Step>

            <Step n={2} title="Scan your plate" done={hasFoods}>
                <p className="mb-3 text-sm text-muted">The AI finds the foods on your plate and lists them for you.</p>

                {/* One input opens the camera directly on phones, the other the photo library. */}
                <input ref={cameraRef} type="file" accept="image/*" capture="environment" className="hidden" onChange={onPick} />
                <input ref={galleryRef} type="file" accept="image/*" className="hidden" onChange={onPick} />

                {noCredits ? (
                    <Notice tone="warn">You have no scan credits left. You can still add the foods by name below.</Notice>
                ) : (
                    <div className="flex gap-3">
                        <Button type="button" onClick={() => cameraRef.current.click()} className="flex-1">
                            <Icon name="scan" size={18} className="mr-2 inline align-[-0.25em]" />
                            Scan a plate
                        </Button>
                        <Button type="button" variant="secondary" onClick={() => galleryRef.current.click()} className="flex-1">
                            From gallery
                        </Button>
                    </div>
                )}
                <p className="mt-2 text-xs text-faint">
                    {user.is_admin ? 'Admin: scans are free.' : `Scan credits left: ${user.scan_credits} (one per scan; failed scans are refunded)`}
                </p>

                <button type="button" onClick={() => setFoods([...foods, emptyFood()])} disabled={foods.length >= 10} className="mt-3 text-sm font-semibold text-fg underline disabled:opacity-40">
                    No photo? Add a food by name
                </button>
            </Step>

            <Step n={3} title="How much of each?" locked={!hasFoods} lockedHint="Scan your plate or add a food first." done={hasFoods && ready}>
                {scanned && <p className="mb-3 text-sm text-muted">These came from your photo. Type how much you ate of each one.</p>}

                <ul className="space-y-3">
                    {foods.map((f, index) => (
                        <li key={f.id} className={`rounded-2xl p-3 ${CARD_TINTS[index % CARD_TINTS.length]}`}>
                            <div className="flex items-center gap-2">
                                <input
                                    value={f.name}
                                    onChange={(e) => setFood(f.id, 'name', e.target.value)}
                                    maxLength={80}
                                    placeholder="Food, e.g. Rice"
                                    aria-label={`Food ${index + 1}`}
                                    className={SMALL_INPUT}
                                />
                                <button type="button" aria-label={`Remove food ${index + 1}`} onClick={() => removeFood(f.id)} className="shrink-0 px-2 text-muted hover:text-danger">
                                    ✕
                                </button>
                            </div>
                            <div className="mt-2 flex items-center gap-2">
                                <input
                                    value={f.grams}
                                    onChange={(e) => setFood(f.id, 'grams', e.target.value.replace(',', '.'))}
                                    inputMode="decimal"
                                    placeholder={f.hint ? `about ${f.hint}` : 'Weight'}
                                    aria-label={`Grams of food ${index + 1}`}
                                    className={`${SMALL_INPUT} w-32`}
                                />
                                <span className="text-sm text-muted">g</span>
                            </div>
                        </li>
                    ))}
                </ul>

                {foods.length < 10 && (
                    <button type="button" onClick={() => setFoods([...foods, emptyFood()])} className="mt-3 text-sm font-semibold text-fg underline">
                        ＋ Add another food
                    </button>
                )}
            </Step>

            <Step n={4} title="Calculate with AI" locked={!hasFoods || !ready} lockedHint="Enter the weight of every food first.">
                <p className="mb-3 text-sm text-muted">The AI works out the calories and nutrition for exactly what you ate.</p>
                <Button type="submit" disabled={!ready} className="w-full">
                    Calculate with AI
                </Button>
            </Step>
        </form>
    );
}

/** A numbered card. A locked step shows only its title and a hint, so the order is clear. */
function Step({ n, title, done = false, locked = false, lockedHint, children }) {
    return (
        <section className={`rounded-3xl bg-surface p-5 shadow-sm shadow-black/5 transition ${locked ? 'opacity-60' : ''}`}>
            <div className={`flex items-center gap-3 ${locked ? '' : 'mb-4'}`}>
                <span
                    className={`flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-bold ${
                        done ? 'bg-mint text-mint-fg' : 'bg-accent text-accent-fg'
                    }`}
                    aria-hidden="true"
                >
                    {done ? '✓' : n}
                </span>
                <h2 className="font-semibold text-fg">
                    <span className="sr-only">Step {n}: </span>
                    {title}
                </h2>
            </div>
            {locked ? <p className="mt-1 pl-10 text-sm text-muted">{lockedHint}</p> : children}
        </section>
    );
}

function ManualForm({ date, meal, setMeal, onSaved }) {
    const [form, setForm] = useState({ name: '', portion: '', calories: '', protein: '', carbs: '', fat: '' });
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(false);

    const set = (key) => (e) => setForm({ ...form, [key]: e.target.value });

    async function submit(e) {
        e.preventDefault();
        setBusy(true);
        setError(null);

        try {
            await api('/food-log', {
                method: 'POST',
                body: {
                    eaten_on: date,
                    meal_type: meal,
                    name: form.name,
                    portion_grams: num(form.portion),
                    calories: num(form.calories),
                    protein_g: num(form.protein),
                    carbs_g: num(form.carbs),
                    fat_g: num(form.fat),
                },
            });
            onSaved();
        } catch (err) {
            setError(err instanceof ApiError ? err : new ApiError('Something went wrong.', 0));
        } finally {
            setBusy(false);
        }
    }

    const fieldError = (name) => error?.errors?.[name]?.[0];

    return (
        <form onSubmit={submit}>
            <MealSelect meal={meal} setMeal={setMeal} />

            <Field label="What did you eat?" value={form.name} onChange={set('name')} maxLength={80} required error={fieldError('name')} />

            <div className="grid grid-cols-2 gap-3">
                <Field label="Calories (kcal)" inputMode="decimal" value={form.calories} onChange={set('calories')} required error={fieldError('calories')} />
                <Field label="Portion (g), optional" inputMode="decimal" value={form.portion} onChange={set('portion')} error={fieldError('portion_grams')} />
            </div>

            <div className="grid grid-cols-3 gap-3">
                <Field label="Protein (g)" inputMode="decimal" value={form.protein} onChange={set('protein')} error={fieldError('protein_g')} />
                <Field label="Carbs (g)" inputMode="decimal" value={form.carbs} onChange={set('carbs')} error={fieldError('carbs_g')} />
                <Field label="Fat (g)" inputMode="decimal" value={form.fat} onChange={set('fat')} error={fieldError('fat_g')} />
            </div>

            {error && Object.keys(error.errors).length === 0 && <Notice tone="error">{error.message}</Notice>}

            <Button type="submit" busy={busy} className="w-full">
                Add to my log
            </Button>
        </form>
    );
}

const TABS = [
    ['ai', 'AI calculate'],
    ['manual', 'Enter manually'],
];

export default function AddFoodPage() {
    const [params] = useSearchParams();
    const navigate = useNavigate();

    const date = isDateStr(params.get('date')) ? params.get('date') : todayStr();
    const [meal, setMeal] = useState(MEALS.some(([k]) => k === params.get('meal')) ? params.get('meal') : defaultMeal());
    const [mode, setMode] = useState('ai'); // ai | manual
    const [result, setResult] = useState(null); // what the AI worked out, waiting for the customer to confirm
    const [prefill, setPrefill] = useState(null); // foods carried over to the "AI calculate" form
    const backTo = date === todayStr() ? '/food' : `/food?date=${date}`;
    const done = () => navigate(backTo);

    function pick(key) {
        setMode(key);
        setResult(null);
        setPrefill(null);
    }

    // "Change foods" after a calculation: the same foods come back as editable rows,
    // so a forgotten item can be added without starting over.
    function changeFoods(rows) {
        setPrefill(rows.map((r) => ({ id: nextId++, name: r.name, grams: String(r.grams) })));
        setResult(null);
        setMode('ai');
    }

    const tab = (key) =>
        `flex-1 rounded-full px-3 py-2 text-sm font-semibold transition ${mode === key ? 'bg-accent text-accent-fg' : 'text-muted hover:text-fg'}`;

    return (
        <Screen title="Add food" footer={<Link to={backTo} className="underline">← Cancel</Link>}>
            <p className="mb-4 text-sm text-muted">Adding to {prettyDate(date)}.</p>

            <div className="mb-5 flex rounded-full bg-surface p-1 shadow-sm shadow-black/5 ring-1 ring-line" role="tablist">
                {TABS.map(([key, label]) => (
                    <button key={key} role="tab" aria-selected={mode === key} className={tab(key)} onClick={() => pick(key)}>
                        {label}
                    </button>
                ))}
            </div>

            {mode === 'manual' && <ManualForm date={date} meal={meal} setMeal={setMeal} onSaved={done} />}
            {mode !== 'manual' && result && <ResultView result={result} date={date} meal={meal} onSaved={done} onChangeFoods={changeFoods} />}
            {mode === 'ai' && !result && <TypeForm key={prefill ? 'prefilled' : 'blank'} initialFoods={prefill} meal={meal} setMeal={setMeal} onResult={setResult} />}
        </Screen>
    );
}
