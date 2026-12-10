import { useCallback, useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, ApiError } from '../api';
import { useAuth } from '../auth';
import { shortDate, todayStr } from '../dates';
import { compressImage } from '../image';
import PhotoPicker from '../PhotoPicker';
import PinInput from '../PinInput';
import { Button, Field, Notice, Screen } from '../ui';
import UnitPreferencesCard from '../UnitPreferencesCard';
import { cmToFeetInches, displayToCm, displayToKg, feetInchesToCm, formatLength, formatWeight, kgToDisplay, useUnits } from '../units';
import WeeklyCheckinModal from '../WeeklyCheckinModal';

const SEXES = [
    ['male', 'Male'],
    ['female', 'Female'],
];

const GOALS = [
    ['lose', 'Lose weight'],
    ['muscle', 'Build muscle'],
    ['fit', 'Stay fit'],
];

const ACTIVITIES = [
    ['sedentary', 'Sedentary'],
    ['light', 'Lightly active'],
    ['moderate', 'Moderate'],
    ['very', 'Very active'],
];

const LEVELS = [
    ['beginner', 'Beginner'],
    ['intermediate', 'Intermediate'],
    ['advanced', 'Advanced'],
];

const MEASUREMENT_LIST = [
    ['waist_cm', 'Waist'],
    ['chest_cm', 'Chest'],
    ['hips_cm', 'Hips'],
    ['arm_cm', 'Arm'],
    ['thigh_cm', 'Thigh'],
];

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

function ageFromDob(dob) {
    if (!dob) return null;
    const [y, m, d] = dob.split('-').map(Number);
    if (!y || !m || !d) return null;
    const now = new Date();
    let years = now.getFullYear() - y;
    const beforeBirthday = now.getMonth() + 1 < m || (now.getMonth() + 1 === m && now.getDate() < d);
    if (beforeBirthday) years -= 1;

    return years >= 0 && years <= 120 ? years : null;
}

function dobBounds() {
    const now = new Date();
    const pad = (n) => String(n).padStart(2, '0');
    const fmt = (y) => `${y}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;

    return { min: fmt(now.getFullYear() - 100), max: fmt(now.getFullYear() - 13) };
}

export default function ProfilePage() {
    const { user, setUser, logout } = useAuth();
    const { weightUnit, heightUnit, lengthUnit, isHeightFt } = useUnits();

    const [loading, setLoading] = useState(true);
    const [latestBody, setLatestBody] = useState(null);
    const [checkin, setCheckin] = useState(null);
    const [photos, setPhotos] = useState([]);

    const [name, setName] = useState('');
    const [sex, setSex] = useState('');
    const [dob, setDob] = useState('');
    const [age, setAge] = useState('');
    const [heightCm, setHeightCm] = useState('');
    const [heightFt, setHeightFt] = useState('');
    const [heightIn, setHeightIn] = useState('');
    const [weight, setWeight] = useState('');
    const [goal, setGoal] = useState('');
    const [activity, setActivity] = useState('moderate');
    const [level, setLevel] = useState('beginner');
    const [healthNotes, setHealthNotes] = useState('');
    const [recalc, setRecalc] = useState(true);

    const [busy, setBusy] = useState(false);
    const [unitBusy, setUnitBusy] = useState(false);
    const [savedMsg, setSavedMsg] = useState(null);
    const [error, setError] = useState(null);

    const [checkinOpen, setCheckinOpen] = useState(false);

    // Avatar upload state
    const avatarInputRef = useRef(null);
    const [avatarBusy, setAvatarBusy] = useState(false);
    const [avatarError, setAvatarError] = useState(null);

    // Progress photo upload & compare state
    const [newPhotos, setNewPhotos] = useState([]);
    const [uploading, setUploading] = useState(false);
    const [photoError, setPhotoError] = useState(null);
    const [compareMode, setCompareMode] = useState(false);
    const [beforeId, setBeforeId] = useState('');
    const [afterId, setAfterId] = useState('');

    // Security (PIN & Password) state
    const [pinForm, setPinForm] = useState({ current_password: '', pin: '' });
    const [pinBusy, setPinBusy] = useState(false);
    const [pinMsg, setPinMsg] = useState(null);
    const [pinError, setPinError] = useState(null);

    const [pwForm, setPwForm] = useState({ current_password: '', password: '', password_confirmation: '' });
    const [pwBusy, setPwBusy] = useState(false);
    const [pwMsg, setPwMsg] = useState(null);
    const [pwError, setPwError] = useState(null);

    const hydrateForm = useCallback((p, currentWeightUnit) => {
        setName(p.name ?? '');
        setSex(p.sex ?? '');
        setDob(p.date_of_birth ?? '');
        setAge(p.age != null ? String(p.age) : '');
        setGoal(p.goal ?? '');
        setActivity(p.activity ?? 'moderate');
        setLevel(p.level ?? 'beginner');
        setHealthNotes(p.health_notes ?? '');
        setWeight(p.weight_kg != null ? kgToDisplay(p.weight_kg, currentWeightUnit) : '');

        if (p.height_cm != null) {
            setHeightCm(String(p.height_cm));
            const { ft, inches } = cmToFeetInches(p.height_cm);
            setHeightFt(ft);
            setHeightIn(inches);
        }
    }, []);

    const loadAll = useCallback(async () => {
        try {
            const [profileData, photoData] = await Promise.all([api('/profile'), api('/progress-photos')]);
            const wu = profileData.profile?.units?.weight || weightUnit;
            hydrateForm(profileData.profile, wu);
            setLatestBody(profileData.latest_body);
            setCheckin(profileData.checkin);
            const list = photoData.photos || [];
            setPhotos(list);
            if (list.length >= 2) {
                setAfterId(String(list[0].id));
                setBeforeId(String(list[list.length - 1].id));
            }
        } catch (err) {
            setError(err instanceof ApiError ? err : new ApiError('Could not load your profile.', 0));
        } finally {
            setLoading(false);
        }
    }, [hydrateForm, weightUnit]);

    useEffect(() => {
        loadAll();
    }, [loadAll]);

    async function changeUnit(kind, nextVal) {
        if (unitBusy) return;
        setUnitBusy(true);
        setError(null);

        const curKg = displayToKg(weight, weightUnit);
        const curCm = isHeightFt ? feetInchesToCm(heightFt, heightIn) : displayToCm(heightCm, 'cm');

        const body = {
            weight_unit: kind === 'weight' ? nextVal : weightUnit,
            height_unit: kind === 'height' ? nextVal : heightUnit,
            length_unit: kind === 'length' ? nextVal : lengthUnit,
        };

        try {
            const res = await api('/profile/units', { method: 'PATCH', body });
            if (res.user) setUser(res.user);
            if (kind === 'weight' && curKg != null) setWeight(kgToDisplay(curKg, nextVal));
            if (kind === 'height' && curCm != null) {
                if (nextVal === 'ft_in') {
                    const { ft, inches } = cmToFeetInches(curCm);
                    setHeightFt(ft);
                    setHeightIn(inches);
                } else {
                    setHeightCm(String(curCm));
                }
            }
        } catch (err) {
            setError(err instanceof ApiError ? err : new ApiError('Could not switch units.', 0));
        } finally {
            setUnitBusy(false);
        }
    }

    async function saveProfile(e) {
        e.preventDefault();
        setBusy(true);
        setError(null);
        setSavedMsg(null);

        const resolvedHeightCm = isHeightFt ? feetInchesToCm(heightFt, heightIn) : displayToCm(heightCm, 'cm');
        const resolvedWeightKg = displayToKg(weight, weightUnit);

        try {
            const res = await api('/profile', {
                method: 'PUT',
                body: {
                    name: name.trim(),
                    weight_unit: weightUnit,
                    height_unit: heightUnit,
                    length_unit: lengthUnit,
                    sex,
                    ...(dob ? { date_of_birth: dob } : { age: Number(age) }),
                    height_cm: resolvedHeightCm,
                    weight_kg: resolvedWeightKg,
                    goal,
                    activity,
                    level,
                    health_notes: healthNotes.trim() || null,
                    recalculate_goals: recalc,
                },
            });
            if (res.user) setUser(res.user);
            setSavedMsg('Profile updated.');
        } catch (err) {
            setError(err instanceof ApiError ? err : new ApiError('Could not save your profile.', 0));
        } finally {
            setBusy(false);
        }
    }

    async function handleAvatarPick(e) {
        const file = e.target.files?.[0];
        e.target.value = '';
        if (!file) return;

        setAvatarBusy(true);
        setAvatarError(null);

        try {
            const blob = await compressImage(file, 512, 0.85);
            const fd = new FormData();
            fd.append('avatar', blob, 'avatar.jpg');
            const res = await api('/profile/avatar', { method: 'POST', body: fd });
            if (res.user) setUser(res.user);
        } catch (err) {
            setAvatarError(err instanceof ApiError ? err.message : 'Could not update profile photo.');
        } finally {
            setAvatarBusy(false);
        }
    }

    async function removeAvatar() {
        setAvatarBusy(true);
        setAvatarError(null);

        try {
            const res = await api('/profile/avatar', { method: 'DELETE' });
            if (res.user) setUser(res.user);
        } catch (err) {
            setAvatarError(err instanceof ApiError ? err.message : 'Could not remove profile photo.');
        } finally {
            setAvatarBusy(false);
        }
    }

    async function uploadNewPhotos() {
        if (!newPhotos.length) return;
        setUploading(true);
        setPhotoError(null);

        try {
            const fd = new FormData();
            fd.append('taken_on', todayStr());
            newPhotos.forEach((p, idx) => {
                fd.append(`photos[${idx}]`, p.blob, `progress-${idx}.jpg`);
                fd.append(`poses[${idx}]`, p.pose);
            });

            const res = await api('/progress-photos', { method: 'POST', body: fd });
            newPhotos.forEach((p) => p.preview && URL.revokeObjectURL(p.preview));
            setNewPhotos([]);
            setPhotos((prev) => [...(res.photos || []), ...prev]);
        } catch (err) {
            setPhotoError(err instanceof ApiError ? err.message : 'Could not upload photos.');
        } finally {
            setUploading(false);
        }
    }

    async function deletePhoto(id) {
        try {
            await api(`/progress-photos/${id}`, { method: 'DELETE' });
            setPhotos((prev) => prev.filter((p) => p.id !== id));
        } catch (err) {
            setPhotoError(err instanceof ApiError ? err.message : 'Could not delete photo.');
        }
    }

    async function savePin(e) {
        e.preventDefault();
        setPinBusy(true);
        setPinError(null);
        setPinMsg(null);

        try {
            const res = await api('/profile/pin', { method: 'PUT', body: pinForm });
            if (res.user) setUser(res.user);
            setPinForm({ current_password: '', pin: '' });
            setPinMsg('Your 4-digit PIN has been updated.');
        } catch (err) {
            setPinError(err instanceof ApiError ? err : new ApiError('Could not update PIN.', 0));
        } finally {
            setPinBusy(false);
        }
    }

    async function savePassword(e) {
        e.preventDefault();
        setPwBusy(true);
        setPwError(null);
        setPwMsg(null);

        try {
            await api('/profile/password', { method: 'PUT', body: pwForm });
            setPwForm({ current_password: '', password: '', password_confirmation: '' });
            setPwMsg('Your password has been updated.');
        } catch (err) {
            setPwError(err instanceof ApiError ? err : new ApiError('Could not update password.', 0));
        } finally {
            setPwBusy(false);
        }
    }

    const fieldError = (key) => error?.errors?.[key]?.[0];

    // Group photos by date for the timeline view.
    const groupedPhotos = photos.reduce((acc, p) => {
        (acc[p.taken_on] ||= []).push(p);
        return acc;
    }, {});

    const beforePhoto = photos.find((p) => String(p.id) === String(beforeId));
    const afterPhoto = photos.find((p) => String(p.id) === String(afterId));

    return (
        <Screen
            title="My profile"
            footer={
                <button type="button" className="underline" onClick={logout}>
                    Sign out ({user.email})
                </button>
            }
        >
            {loading ? (
                <p className="text-muted">Loading…</p>
            ) : (
                <>
                    {/* Profile photo card */}
                    <section className="mb-4 flex items-center gap-4 rounded-3xl bg-surface p-5 shadow-sm shadow-black/5">
                        <div className="relative flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-full bg-surface-2 text-xl font-bold text-fg ring-1 ring-line">
                            {user.avatar_url ? (
                                <img src={user.avatar_url} alt={user.name} className="size-full object-cover" />
                            ) : (
                                (user.name?.[0] || '?').toUpperCase()
                            )}
                        </div>
                        <div className="min-w-0 flex-1">
                            <div className="truncate font-semibold text-fg">{user.name}</div>
                            <div className="truncate text-xs text-muted">{user.email}</div>
                            <div className="mt-2.5 flex flex-wrap gap-2">
                                <input
                                    ref={avatarInputRef}
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    onChange={handleAvatarPick}
                                    className="hidden"
                                />
                                <button
                                    type="button"
                                    disabled={avatarBusy}
                                    onClick={() => avatarInputRef.current?.click()}
                                    className="rounded-full bg-accent px-3.5 py-1.5 text-xs font-semibold text-accent-fg hover:opacity-90 disabled:opacity-50"
                                >
                                    {avatarBusy ? 'Saving…' : user.avatar_url ? 'Change photo' : 'Add photo'}
                                </button>
                                {user.avatar_url && (
                                    <button
                                        type="button"
                                        disabled={avatarBusy}
                                        onClick={removeAvatar}
                                        className="rounded-full bg-surface-2 px-3.5 py-1.5 text-xs font-semibold text-muted hover:text-danger disabled:opacity-50"
                                    >
                                        Remove
                                    </button>
                                )}
                            </div>
                            {avatarError && <p className="mt-1.5 text-xs text-danger">{avatarError}</p>}
                        </div>
                    </section>

                    {/* Independent unit preferences */}
                    <UnitPreferencesCard
                        values={{ weight: weightUnit, height: heightUnit, length: lengthUnit }}
                        onChange={changeUnit}
                        disabled={unitBusy}
                    />

                    {/* Weekly check-in card */}
                    <section className="mb-4 rounded-3xl bg-mint p-5 text-mint-fg [--accent-fg:#ffffff] [--accent:#16241a] [--fg:#16241a] [--muted:#41563f]">
                        <div className="text-xs font-medium uppercase tracking-wide text-muted">Weekly progress check-in</div>
                        <div className="mt-1 text-lg font-bold text-fg">
                            {checkin?.due
                                ? 'Your weekly check-in is ready'
                                : checkin?.days_until_next > 0
                                    ? `Next check-in in ${checkin.days_until_next} day${checkin.days_until_next === 1 ? '' : 's'}`
                                    : 'Up to date'}
                        </div>
                        <p className="mt-1 text-sm text-fg">
                            Log your latest weight, measurements, or progress photos anytime.
                        </p>
                        <Button type="button" onClick={() => setCheckinOpen(true)} className="mt-3 w-full">
                            Update progress now
                        </Button>
                    </section>

                    {/* Latest body measurements snapshot */}
                    <section className="mb-4 rounded-3xl bg-surface p-5 shadow-sm shadow-black/5">
                        <div className="mb-3 flex items-center justify-between">
                            <h2 className="font-semibold text-fg">Latest measurements</h2>
                            <Link to="/body" className="text-xs font-semibold text-brand hover:underline">
                                Full history ›
                            </Link>
                        </div>
                        {latestBody ? (
                            <div className="grid grid-cols-3 gap-2 text-center">
                                <div className="rounded-2xl bg-surface-2 p-2.5">
                                    <div className="text-[11px] text-muted">Weight</div>
                                    <div className="mt-0.5 text-sm font-bold text-fg">{formatWeight(latestBody.weight_kg, weightUnit)}</div>
                                </div>
                                {MEASUREMENT_LIST.map(([key, label]) => (
                                    <div key={key} className="rounded-2xl bg-surface-2 p-2.5">
                                        <div className="text-[11px] text-muted">{label}</div>
                                        <div className="mt-0.5 text-sm font-bold text-fg">{formatLength(latestBody[key], lengthUnit)}</div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="text-sm text-muted">No measurements logged yet.</p>
                        )}
                    </section>

                    {/* Editable personal & fitness details */}
                    <section className="mb-5 rounded-3xl bg-surface p-5 shadow-sm shadow-black/5">
                        <h2 className="mb-4 font-semibold text-fg">Personal &amp; fitness details</h2>

                        <form onSubmit={saveProfile} noValidate>
                            <Field label="Name" value={name} onChange={(e) => setName(e.target.value)} error={fieldError('name')} />
                            <Choice label="Sex" options={SEXES} value={sex} onChange={setSex} error={fieldError('sex')} />

                            <Field
                                label="Date of birth"
                                type="date"
                                min={dobBounds().min}
                                max={dobBounds().max}
                                value={dob}
                                onChange={(e) => setDob(e.target.value)}
                                error={fieldError('date_of_birth') || fieldError('age')}
                            />
                            {(ageFromDob(dob) ?? (age ? Number(age) : null)) !== null && (
                                <p className="-mt-2.5 mb-4 text-xs font-medium text-muted">
                                    Age: {ageFromDob(dob) ?? Number(age)} years
                                </p>
                            )}

                            <div className={`grid gap-3 ${isHeightFt ? 'grid-cols-1' : 'grid-cols-2'}`}>
                                <Field label={`Weight (${weightUnit})`} inputMode="decimal" value={weight} onChange={(e) => setWeight(e.target.value)} error={fieldError('weight_kg')} />
                                {!isHeightFt && (
                                    <Field label="Height (cm)" inputMode="decimal" value={heightCm} onChange={(e) => setHeightCm(e.target.value)} error={fieldError('height_cm')} />
                                )}
                            </div>

                            {isHeightFt && (
                                <div className="grid grid-cols-2 gap-3">
                                    <Field label="Height (ft)" inputMode="numeric" value={heightFt} onChange={(e) => setHeightFt(e.target.value)} error={fieldError('height_cm')} />
                                    <Field label="Height (in)" inputMode="decimal" value={heightIn} onChange={(e) => setHeightIn(e.target.value)} />
                                </div>
                            )}

                            <Choice label="Primary goal" options={GOALS} value={goal} onChange={setGoal} error={fieldError('goal')} />
                            <Choice label="Activity level" options={ACTIVITIES} value={activity} onChange={setActivity} error={fieldError('activity')} />
                            <Choice label="Exercise experience" options={LEVELS} value={level} onChange={setLevel} error={fieldError('level')} />

                            <label className="mb-4 block">
                                <span className="mb-1.5 block text-sm text-muted">Health notes / injuries (optional)</span>
                                <textarea
                                    rows={2}
                                    maxLength={300}
                                    value={healthNotes}
                                    onChange={(e) => setHealthNotes(e.target.value)}
                                    className="w-full rounded-2xl border border-line bg-surface px-4 py-3 text-fg placeholder:text-faint focus:border-brand focus:outline-none"
                                />
                            </label>

                            <label className="mb-4 flex items-center gap-2.5 text-sm text-fg">
                                <input
                                    type="checkbox"
                                    checked={recalc}
                                    onChange={(e) => setRecalc(e.target.checked)}
                                    className="size-4 accent-brand"
                                />
                                <span>Recalculate my daily calorie &amp; macro targets</span>
                            </label>

                            {error && !Object.keys(error.errors || {}).length && <Notice tone="error">{error.message}</Notice>}
                            {savedMsg && <Notice tone="info">{savedMsg}</Notice>}

                            <Button type="submit" busy={busy} className="w-full">
                                Save profile
                            </Button>
                        </form>
                    </section>

                    {/* Private Progress Photos Gallery & Before/After Compare */}
                    <section className="mb-4 rounded-3xl bg-surface p-5 shadow-sm shadow-black/5">
                        <div className="mb-3 flex items-center justify-between gap-2">
                            <div>
                                <h2 className="font-semibold text-fg">Progress photos</h2>
                                <p className="text-xs text-muted">Private — only you can see these.</p>
                            </div>
                            {photos.length >= 2 && (
                                <button
                                    type="button"
                                    onClick={() => setCompareMode((v) => !v)}
                                    className={`rounded-full px-3 py-1.5 text-xs font-semibold transition ${
                                        compareMode ? 'bg-accent text-accent-fg' : 'bg-surface-2 text-fg hover:bg-line'
                                    }`}
                                >
                                    {compareMode ? 'Timeline' : 'Compare'}
                                </button>
                            )}
                        </div>

                        <div className="mb-4 rounded-2xl bg-surface-2/60 p-3.5">
                            <PhotoPicker items={newPhotos} onChange={setNewPhotos} label="Upload new progress photos" />
                            {newPhotos.length > 0 && (
                                <Button type="button" busy={uploading} onClick={uploadNewPhotos} className="mt-3 w-full">
                                    Save {newPhotos.length} photo{newPhotos.length === 1 ? '' : 's'}
                                </Button>
                            )}
                            {photoError && <p className="mt-2 text-xs text-danger">{photoError}</p>}
                        </div>

                        {photos.length === 0 ? (
                            <p className="text-sm text-muted">No progress photos yet. Add photos above or during your weekly check-in.</p>
                        ) : compareMode ? (
                            <div>
                                <div className="mb-3 grid grid-cols-2 gap-2">
                                    <label className="block">
                                        <span className="mb-1 block text-xs font-medium text-muted">Before</span>
                                        <select
                                            value={beforeId}
                                            onChange={(e) => setBeforeId(e.target.value)}
                                            className="w-full rounded-xl bg-surface-2 px-2.5 py-2 text-xs font-semibold text-fg"
                                        >
                                            {photos.map((p) => (
                                                <option key={p.id} value={p.id}>
                                                    {shortDate(p.taken_on)} ({p.pose})
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    <label className="block">
                                        <span className="mb-1 block text-xs font-medium text-muted">After</span>
                                        <select
                                            value={afterId}
                                            onChange={(e) => setAfterId(e.target.value)}
                                            className="w-full rounded-xl bg-surface-2 px-2.5 py-2 text-xs font-semibold text-fg"
                                        >
                                            {photos.map((p) => (
                                                <option key={p.id} value={p.id}>
                                                    {shortDate(p.taken_on)} ({p.pose})
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                </div>
                                <div className="grid grid-cols-2 gap-2.5">
                                    {[beforePhoto, afterPhoto].map((p, idx) => (
                                        <div key={idx} className="overflow-hidden rounded-2xl bg-surface-2">
                                            {p ? (
                                                <>
                                                    <img src={p.url} alt={`${p.pose} on ${p.taken_on}`} className="aspect-[3/4] w-full object-cover" />
                                                    <div className="px-2.5 py-1.5 text-center text-xs font-medium text-fg">
                                                        {shortDate(p.taken_on)} · {p.pose}
                                                    </div>
                                                </>
                                            ) : null}
                                        </div>
                                    ))}
                                </div>
                            </div>
                        ) : (
                            <div className="space-y-4">
                                {Object.entries(groupedPhotos).map(([date, list]) => (
                                    <div key={date}>
                                        <div className="mb-2 text-xs font-semibold text-muted">{shortDate(date)}</div>
                                        <div className="grid grid-cols-3 gap-2">
                                            {list.map((p) => (
                                                <div key={p.id} className="group relative overflow-hidden rounded-2xl bg-surface-2">
                                                    <img src={p.url} alt={`${p.pose} on ${p.taken_on}`} className="aspect-[3/4] w-full object-cover" />
                                                    <span className="absolute bottom-1.5 left-1.5 rounded-full bg-black/65 px-2 py-0.5 text-[10px] font-semibold capitalize text-white">
                                                        {p.pose}
                                                    </span>
                                                    <button
                                                        type="button"
                                                        onClick={() => deletePhoto(p.id)}
                                                        aria-label="Delete photo"
                                                        className="absolute right-1.5 top-1.5 flex size-6 items-center justify-center rounded-full bg-black/70 text-xs font-bold text-white hover:bg-danger"
                                                    >
                                                        ×
                                                    </button>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>

                    {/* Security: PIN & Password */}
                    <section className="mb-4 rounded-3xl bg-surface p-5 shadow-sm shadow-black/5">
                        <h2 className="mb-1 font-semibold text-fg">Security</h2>
                        <p className="mb-4 text-xs text-muted">Manage your 4-digit quick login PIN and account password.</p>

                        <form onSubmit={savePin} className="mb-6 border-b border-line pb-5" noValidate>
                            <h3 className="mb-3 text-sm font-semibold text-fg">
                                {user.has_pin ? 'Change 4-digit PIN' : 'Set a 4-digit PIN'}
                            </h3>
                            <Field
                                label="Current password"
                                type="password"
                                autoComplete="current-password"
                                value={pinForm.current_password}
                                onChange={(e) => setPinForm((f) => ({ ...f, current_password: e.target.value }))}
                                error={pinError?.errors?.current_password?.[0]}
                            />
                            <PinInput
                                label="New 4-digit PIN"
                                value={pinForm.pin}
                                onChange={(pin) => setPinForm((f) => ({ ...f, pin }))}
                                masked={false}
                                error={pinError?.errors?.pin?.[0]}
                            />
                            {pinError && !Object.keys(pinError.errors || {}).length && <Notice tone="error">{pinError.message}</Notice>}
                            {pinMsg && <Notice tone="info">{pinMsg}</Notice>}
                            <Button
                                type="submit"
                                variant="secondary"
                                busy={pinBusy}
                                disabled={!pinForm.current_password || pinForm.pin.length !== 4}
                                className="w-full"
                            >
                                {user.has_pin ? 'Update PIN' : 'Save PIN'}
                            </Button>
                        </form>

                        <form onSubmit={savePassword} noValidate>
                            <h3 className="mb-3 text-sm font-semibold text-fg">Change password</h3>
                            <Field
                                label="Current password"
                                type="password"
                                autoComplete="current-password"
                                value={pwForm.current_password}
                                onChange={(e) => setPwForm((f) => ({ ...f, current_password: e.target.value }))}
                                error={pwError?.errors?.current_password?.[0]}
                            />
                            <Field
                                label="New password (min 8 characters)"
                                type="password"
                                autoComplete="new-password"
                                value={pwForm.password}
                                onChange={(e) => setPwForm((f) => ({ ...f, password: e.target.value }))}
                                error={pwError?.errors?.password?.[0]}
                            />
                            <Field
                                label="Confirm new password"
                                type="password"
                                autoComplete="new-password"
                                value={pwForm.password_confirmation}
                                onChange={(e) => setPwForm((f) => ({ ...f, password_confirmation: e.target.value }))}
                            />
                            {pwError && !Object.keys(pwError.errors || {}).length && <Notice tone="error">{pwError.message}</Notice>}
                            {pwMsg && <Notice tone="info">{pwMsg}</Notice>}
                            <Button
                                type="submit"
                                variant="secondary"
                                busy={pwBusy}
                                disabled={!pwForm.current_password || pwForm.password.length < 8 || !pwForm.password_confirmation}
                                className="w-full"
                            >
                                Update password
                            </Button>
                        </form>
                    </section>

                    <WeeklyCheckinModal
                        open={checkinOpen}
                        onClose={() => setCheckinOpen(false)}
                        onSaved={() => loadAll()}
                    />
                </>
            )}
        </Screen>
    );
}
