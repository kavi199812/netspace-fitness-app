// Labels and small helpers shared by the Workouts pages. DB weights are in kg; display adapts to unit.

import { displayToKg, formatWeight } from './units';

export const MUSCLES = [
    ['chest', 'Chest'],
    ['back', 'Back'],
    ['shoulders', 'Shoulders'],
    ['arms', 'Arms'],
    ['legs', 'Legs'],
    ['core', 'Core'],
    ['full_body', 'Full body'],
    ['cardio', 'Cardio'],
];

export const EQUIPMENT = [
    ['bodyweight', 'Bodyweight'],
    ['dumbbell', 'Dumbbell'],
    ['barbell', 'Barbell'],
    ['kettlebell', 'Kettlebell'],
    ['machine', 'Machine'],
    ['cable', 'Cable'],
    ['band', 'Resistance band'],
    ['other', 'Other'],
];

export const TRACKING = [
    ['weight_reps', 'Weight and reps'],
    ['reps', 'Reps only (bodyweight)'],
    ['time', 'Time (seconds)'],
];

export const LEVEL_LABEL = { beginner: 'Beginner', intermediate: 'Intermediate', advanced: 'Advanced' };
export const PLACE_LABEL = { home: 'Home', gym: 'Gym' };
export const label = (pairs, key) => pairs.find(([k]) => k === key)?.[1] ?? key;

/** "12", "12,5" or "" -> number or null (NaN counts as null). */
export function toNum(v) {
    const s = String(v ?? '').trim().replace(',', '.');
    if (s === '') return null;
    const n = Number(s);

    return Number.isFinite(n) ? n : null;
}

export const kg = (n) => (Number.isInteger(n) ? String(n) : String(Math.round(n * 10) / 10));

export function fmtDuration(sec) {
    if (sec < 60) return `${sec} s`;
    const m = Math.floor(sec / 60);
    const s = sec % 60;

    return s ? `${m} min ${s} s` : `${m} min`;
}

export function setText(tracking, s, unit = 'metric') {
    if (tracking === 'time') return fmtDuration(s.duration_sec ?? 0);
    if (tracking === 'reps') return `${s.reps} reps`;

    return `${formatWeight(s.weight_kg ?? 0, unit)} × ${s.reps}`;
}

/** Body to send for a set, or null if the numbers are missing/invalid for this exercise type. */
export function setPayload(tracking, v, unit = 'metric') {
    const weight = displayToKg(v.weight, unit);
    const reps = toNum(v.reps);
    const sec = toNum(v.sec);

    if (tracking === 'weight_reps') return weight === null || reps === null ? null : { weight_kg: weight, reps };
    if (tracking === 'reps') return reps === null ? null : { reps };

    return sec === null ? null : { duration_sec: sec };
}

export const sessionVolume = (exercises) =>
    exercises.reduce((sum, e) => sum + e.sets.reduce((s, x) => s + (x.weight_kg ?? 0) * (x.reps ?? 0), 0), 0);
