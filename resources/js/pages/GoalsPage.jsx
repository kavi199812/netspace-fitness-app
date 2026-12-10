import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { api, ApiError } from '../api';
import { Button, Field, Notice, Screen, Select } from '../ui';
import { cmToFeetInches, displayToCm, displayToKg, feetInchesToCm, kgToDisplay, useUnits } from '../units';

const num = (v) => (String(v).trim() === '' ? null : Number(String(v).replace(',', '.')));

export default function GoalsPage() {
    const navigate = useNavigate();
    const { weightUnit, isHeightFt } = useUnits();
    const [loaded, setLoaded] = useState(false);
    const [goals, setGoals] = useState({ calories: '', protein_g: '', carbs_g: '', fat_g: '' });
    const [body, setBody] = useState({ sex: 'female', age: '', height_cm: '', height_ft: '', height_in: '', weight: '', activity: 'light', goal: 'maintain' });
    const [suggestion, setSuggestion] = useState(null);
    const [calcError, setCalcError] = useState(null);
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(null); // 'calc' | 'save'

    useEffect(() => {
        api('/goals')
            .then((data) => {
                if (data.goals) setGoals(Object.fromEntries(Object.entries(data.goals).map(([k, v]) => [k, String(v)])));
                if (data.profile?.sex) {
                    const { ft, inches } = cmToFeetInches(data.profile.height_cm);
                    setBody({
                        sex: data.profile.sex,
                        age: data.profile.age ?? '',
                        height_cm: data.profile.height_cm ?? '',
                        height_ft: ft,
                        height_in: inches,
                        weight: kgToDisplay(data.profile.weight_kg, weightUnit),
                        activity: data.profile.activity ?? 'light',
                        goal: data.profile.goal ?? 'maintain',
                    });
                }
            })
            .catch(() => {})
            .finally(() => setLoaded(true));
    }, [weightUnit]);

    const setG = (key) => (e) => setGoals({ ...goals, [key]: e.target.value });
    const setB = (key) => (e) => setBody({ ...body, [key]: e.target.value });

    const bodyPayload = () => ({
        sex: body.sex,
        age: num(body.age),
        height_cm: isHeightFt ? feetInchesToCm(body.height_ft, body.height_in) : displayToCm(body.height_cm, 'cm'),
        weight_kg: displayToKg(body.weight, weightUnit),
        activity: body.activity,
        goal: body.goal,
    });

    async function calculate() {
        setBusy('calc');
        setCalcError(null);
        setSuggestion(null);

        try {
            const res = await api('/goals/calculate', {
                method: 'POST',
                body: bodyPayload(),
            });
            setSuggestion(res.suggestion);
        } catch (e) {
            setCalcError(e instanceof ApiError ? e : new ApiError('Something went wrong.', 0));
        } finally {
            setBusy(null);
        }
    }

    function useSuggestion() {
        setGoals({
            calories: String(suggestion.calories),
            protein_g: String(suggestion.protein_g),
            carbs_g: String(suggestion.carbs_g),
            fat_g: String(suggestion.fat_g),
        });
        setSuggestion(null);
    }

    async function save(e) {
        e.preventDefault();
        setBusy('save');
        setError(null);

        const bp = bodyPayload();
        const hasBody = bp.age != null && bp.height_cm != null && bp.weight_kg != null;

        try {
            await api('/goals', {
                method: 'PUT',
                body: {
                    calories: num(goals.calories),
                    protein_g: num(goals.protein_g),
                    carbs_g: num(goals.carbs_g),
                    fat_g: num(goals.fat_g),
                    profile: hasBody ? bp : null,
                },
            });
            navigate('/food');
        } catch (err) {
            setError(err instanceof ApiError ? err : new ApiError('Something went wrong.', 0));
        } finally {
            setBusy(null);
        }
    }

    const fe = (name) => error?.errors?.[name]?.[0];
    const ce = (name) => calcError?.errors?.[name]?.[0];

    if (!loaded) return <Screen title="Daily goals" footer={<Link to="/" className="underline">← Main menu</Link>}><p className="text-muted">Loading…</p></Screen>;

    return (
        <Screen title="Daily goals" footer={<Link to="/" className="underline">← Main menu</Link>}>
            <h2 className="mb-2 text-lg font-semibold text-fg">Your targets</h2>
            <form onSubmit={save}>
                <Field label="Calories per day (kcal)" inputMode="numeric" value={goals.calories} onChange={setG('calories')} required error={fe('calories')} />
                <div className="grid grid-cols-3 gap-3">
                    <Field label="Protein (g)" inputMode="numeric" value={goals.protein_g} onChange={setG('protein_g')} required error={fe('protein_g')} />
                    <Field label="Carbs (g)" inputMode="numeric" value={goals.carbs_g} onChange={setG('carbs_g')} required error={fe('carbs_g')} />
                    <Field label="Fat (g)" inputMode="numeric" value={goals.fat_g} onChange={setG('fat_g')} required error={fe('fat_g')} />
                </div>
                {error && Object.keys(error.errors).length === 0 && <Notice tone="error">{error.message}</Notice>}
                <Button type="submit" busy={busy === 'save'} className="w-full">
                    Save goals
                </Button>
            </form>

            <h2 className="mb-1 mt-8 text-lg font-semibold text-fg">Not sure? Get a suggestion</h2>
            <p className="mb-4 text-sm text-muted">For adults (18+). It&apos;s a general estimate: you can change every number above.</p>

            <Select label="Sex" value={body.sex} onChange={setB('sex')}>
                <option value="female">Female</option>
                <option value="male">Male</option>
            </Select>
            <div className={`grid gap-3 ${isHeightFt ? 'grid-cols-2' : 'grid-cols-3'}`}>
                <Field label="Age" inputMode="numeric" value={body.age} onChange={setB('age')} error={ce('age')} />
                {!isHeightFt && <Field label="Height (cm)" inputMode="decimal" value={body.height_cm} onChange={setB('height_cm')} error={ce('height_cm')} />}
                <Field label={`Weight (${weightUnit})`} inputMode="decimal" value={body.weight} onChange={setB('weight')} error={ce('weight_kg')} />
            </div>
            {isHeightFt && (
                <div className="grid grid-cols-2 gap-3">
                    <Field label="Height (ft)" inputMode="numeric" value={body.height_ft} onChange={setB('height_ft')} error={ce('height_cm')} />
                    <Field label="Height (in)" inputMode="decimal" value={body.height_in} onChange={setB('height_in')} />
                </div>
            )}
            <Select label="Activity" value={body.activity} onChange={setB('activity')}>
                <option value="sedentary">Little or no exercise</option>
                <option value="light">Light (1-3 days a week)</option>
                <option value="moderate">Moderate (3-5 days a week)</option>
                <option value="very">Very active (6-7 days a week)</option>
            </Select>
            <Select label="Goal" value={body.goal} onChange={setB('goal')}>
                <option value="lose">Lose weight</option>
                <option value="maintain">Maintain weight</option>
                <option value="gain">Gain weight / muscle</option>
            </Select>

            {calcError && Object.keys(calcError.errors).length === 0 && <Notice tone="error">{calcError.message}</Notice>}
            <Button variant="secondary" onClick={calculate} busy={busy === 'calc'} className="w-full">
                Calculate
            </Button>

            {suggestion && (
                <div className="mt-4 rounded-3xl bg-tint-peach p-5">
                    <div className="text-sm text-muted">Suggested</div>
                    <div className="text-2xl font-bold text-fg">{suggestion.calories} kcal</div>
                    <div className="text-sm text-muted">
                        Protein {suggestion.protein_g} g · Carbs {suggestion.carbs_g} g · Fat {suggestion.fat_g} g
                    </div>
                    <div className="mt-1 text-xs text-faint">
                        Maintenance is about {suggestion.tdee} kcal/day (resting {suggestion.bmr}).
                    </div>
                    {suggestion.floored && (
                        <p className="mt-2 text-xs text-warn">
                            This is the lowest amount we suggest. If you want to lose weight faster, please talk to a doctor or dietitian.
                        </p>
                    )}
                    <Button onClick={useSuggestion} className="mt-3 w-full">
                        Use these numbers
                    </Button>
                </div>
            )}

            <p className="mt-6 text-xs text-faint">General guidance only, not medical advice. Speak to a doctor or dietitian before big changes to how you eat.</p>
        </Screen>
    );
}
