import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, ApiError } from '../api';
import { useAuth } from '../auth';
import { compressImage } from '../image';
import { defaultMeal, MEALS, todayStr } from '../dates';
import { Button, Notice, Screen, Select } from '../ui';
import { Icon } from '../icons';
import { CONFIDENCE_STYLE, round, scaled, sumRows, toRow } from '../nutrition';

export default function ScanPage() {
    const { user, setUser } = useAuth();
    const cameraRef = useRef(null);
    const galleryRef = useRef(null);

    const [phase, setPhase] = useState('idle'); // idle | analyzing | result
    const [preview, setPreview] = useState(null);
    const [scanId, setScanId] = useState(null);
    const [items, setItems] = useState([]);
    const [notes, setNotes] = useState('');
    const [error, setError] = useState(null);
    const [saving, setSaving] = useState(false);
    const [saved, setSaved] = useState(false);
    const [meal, setMeal] = useState(defaultMeal());

    useEffect(() => () => preview && URL.revokeObjectURL(preview), [preview]);

    const noCredits = !user.is_admin && user.scan_credits < 1;

    async function onPick(e) {
        const file = e.target.files?.[0];
        e.target.value = ''; // allow picking the same photo again
        if (!file) return;

        setError(null);
        setSaved(false);
        setPhase('analyzing');
        setPreview(URL.createObjectURL(file));

        try {
            const blob = await compressImage(file);
            const form = new FormData();
            form.append('image', blob, 'plate.jpg');

            const data = await api('/scans', { method: 'POST', body: form });

            setUser({ ...user, scan_credits: data.scan_credits });
            setScanId(data.scan.id);
            setNotes(data.scan.result.notes);
            setItems(data.scan.result.items.map(toRow));
            setPhase('result');
        } catch (err) {
            if (err instanceof ApiError && err.status === 402) setUser({ ...user, scan_credits: 0 });
            setError(err.message || 'Something went wrong.');
            setPhase('idle');
            setPreview(null);
        }
    }

    async function save() {
        setSaving(true);
        setError(null);

        try {
            await api(`/scans/${scanId}`, { method: 'PATCH', body: { items: items.map(scaled), eaten_on: todayStr(), meal_type: meal } });
            setSaved(true);
        } catch (err) {
            setError(err.message || 'Could not save.');
        } finally {
            setSaving(false);
        }
    }

    function reset() {
        setPhase('idle');
        setPreview(null);
        setItems([]);
        setSaved(false);
        setError(null);
    }

    const setGrams = (index, value) =>
        setItems(items.map((it, i) => (i === index ? { ...it, grams: Math.max(0, Math.min(5000, Number(value) || 0)) } : it)));

    const rows = items.map(scaled);
    const totals = sumRows(rows);

    return (
        <Screen title="Scan your plate" footer={<Link to="/" className="underline">← Main menu</Link>}>
            {/* One input opens the camera directly on phones, the other the photo library. */}
            <input ref={cameraRef} type="file" accept="image/*" capture="environment" className="hidden" onChange={onPick} />
            <input ref={galleryRef} type="file" accept="image/*" className="hidden" onChange={onPick} />

            {error && <Notice tone="error">{error}</Notice>}

            {phase === 'idle' && (
                <>
                    <p className="mb-5 text-muted">
                        Take a photo of your meal from above, with the whole plate in view. Good light helps.
                    </p>
                    {noCredits ? (
                        <Notice tone="warn">You have no scan credits left.</Notice>
                    ) : (
                        <div className="flex flex-col gap-3">
                            <Button onClick={() => cameraRef.current.click()}><Icon name="scan" size={18} className="mr-2 inline align-[-0.25em]" />Take a photo</Button>
                            <Button variant="secondary" onClick={() => galleryRef.current.click()}>
                                Choose from gallery
                            </Button>
                        </div>
                    )}
                    <p className="mt-4 text-sm text-muted">
                        {user.is_admin ? 'Admin: scans are free.' : `Credits left: ${user.scan_credits} (one per scan; failed scans are refunded)`}
                    </p>
                </>
            )}

            {phase === 'analyzing' && (
                <div className="text-center">
                    {preview && <img src={preview} alt="Your meal" className="mx-auto mb-4 max-h-64 rounded-2xl object-cover" />}
                    <p className="animate-pulse text-muted">Analyzing your meal…</p>
                </div>
            )}

            {phase === 'result' && (
                <>
                    {preview && <img src={preview} alt="Your meal" className="mb-4 max-h-48 w-full rounded-2xl object-cover" />}

                    <div className="mb-4 rounded-3xl bg-tint-mint p-5">
                        <div className="text-sm text-muted">Total</div>
                        <div className="text-3xl font-bold text-fg">{Math.round(totals.calories)} kcal</div>
                        <div className="mt-1 text-sm text-muted">
                            Protein {round(totals.protein_g, 1)} g · Carbs {round(totals.carbs_g, 1)} g · Fat {round(totals.fat_g, 1)} g
                        </div>
                    </div>

                    <ul className="mb-4 space-y-3">
                        {items.map((it, index) => (
                            <li key={index} className="rounded-3xl bg-surface p-5 shadow-sm shadow-black/5">
                                <div className="flex items-start justify-between gap-2">
                                    <div className="font-semibold text-fg">{it.name}</div>
                                    <div className="flex items-center gap-2">
                                        <span className={`rounded-full px-2 py-0.5 text-xs ${CONFIDENCE_STYLE[it.confidence]}`}>{it.confidence}</span>
                                        <button
                                            aria-label={`Remove ${it.name}`}
                                            className="text-muted hover:text-danger"
                                            onClick={() => setItems(items.filter((_, i) => i !== index))}
                                        >
                                            ✕
                                        </button>
                                    </div>
                                </div>
                                <div className="mt-2 flex items-center gap-2 text-sm text-muted">
                                    <input
                                        type="number"
                                        inputMode="decimal"
                                        min="0"
                                        max="5000"
                                        value={it.grams}
                                        onChange={(e) => setGrams(index, e.target.value)}
                                        className="w-24 rounded-xl border border-line bg-bg px-2 py-1.5 text-fg"
                                        aria-label={`Grams of ${it.name}`}
                                    />
                                    <span>g</span>
                                </div>
                                <div className="mt-2 text-sm text-muted">
                                    {rows[index].calories} kcal · P {rows[index].protein_g} · C {rows[index].carbs_g} · F {rows[index].fat_g}
                                </div>
                            </li>
                        ))}
                    </ul>

                    {items.length === 0 && <Notice tone="warn">All items removed. Scan again or go back.</Notice>}
                    {notes && <p className="mb-4 text-sm text-muted">ℹ️ {notes}</p>}
                    <p className="mb-4 text-xs text-faint">
                        AI estimates are approximate. Adjust the grams if a portion looks wrong. Not medical or dietary advice.
                    </p>

                    {saved ? (
                        <>
                            <Notice tone="info">Added to your log ✓</Notice>
                            <Link to="/food" className="mb-3 block text-center text-fg underline">
                                View my log
                            </Link>
                        </>
                    ) : (
                        <>
                            <Select label="Add to" value={meal} onChange={(e) => setMeal(e.target.value)}>
                                {MEALS.map(([key, label]) => (
                                    <option key={key} value={key}>
                                        {label}
                                    </option>
                                ))}
                            </Select>
                            <Button onClick={save} busy={saving} disabled={items.length === 0} className="w-full">
                                Save to my log
                            </Button>
                        </>
                    )}
                    <Button variant="secondary" onClick={reset} className="mt-3 w-full">
                        Scan another
                    </Button>
                </>
            )}
        </Screen>
    );
}
