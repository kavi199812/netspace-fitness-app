// Independent unit conversion helpers:
//   weight: 'kg' | 'lb'
//   height: 'cm' | 'ft_in'
//   length: 'cm' | 'in' (body measurements)
// The database always stores canonical Metric values (kg, cm).

import { useAuth } from './auth';

export const KG_TO_LB = 2.2046226218;
export const CM_PER_IN = 2.54;

const round1 = (n) => Math.round(n * 10) / 10;

export const isLb = (u) => u === 'lb' || u === 'imperial';
export const isInch = (u) => u === 'in' || u === 'imperial';
export const isFeetIn = (u) => u === 'ft_in' || u === 'imperial';

/** Convert kg -> display number in the chosen weight unit ('kg' | 'lb'). */
export function kgToDisplay(kg, weightUnit) {
    if (kg == null || kg === '') return '';
    const n = Number(kg);
    if (!Number.isFinite(n)) return '';

    return String(isLb(weightUnit) ? round1(n * KG_TO_LB) : round1(n));
}

/** Convert a typed weight string (kg or lb) -> canonical kg number (or null). */
export function displayToKg(value, weightUnit) {
    const raw = String(value ?? '').trim().replace(',', '.');
    if (raw === '') return null;
    const n = Number(raw);
    if (!Number.isFinite(n)) return null;

    return isLb(weightUnit) ? round1(n / KG_TO_LB) : round1(n);
}

/** Format a kg value with its unit label, e.g. "72 kg" or "158.7 lb". */
export function formatWeight(kg, weightUnit) {
    if (kg == null || !Number.isFinite(Number(kg))) return '—';
    const lb = isLb(weightUnit);
    const val = lb ? round1(Number(kg) * KG_TO_LB) : round1(Number(kg));

    return `${val} ${lb ? 'lb' : 'kg'}`;
}

/** Format a weight difference (deltaKg) with +/- sign in the chosen weight unit. */
export function formatWeightDelta(deltaKg, weightUnit) {
    if (deltaKg == null || !Number.isFinite(Number(deltaKg))) return '';
    const lb = isLb(weightUnit);
    const val = lb ? round1(Number(deltaKg) * KG_TO_LB) : round1(Number(deltaKg));
    const sign = val > 0 ? '+' : '';

    return `${sign}${val} ${lb ? 'lb' : 'kg'}`;
}

/** Convert cm -> display length string ('cm' | 'in', rounded to 0.1). */
export function cmToDisplay(cm, lengthUnit) {
    if (cm == null || cm === '') return '';
    const n = Number(cm);
    if (!Number.isFinite(n)) return '';

    return String(isInch(lengthUnit) ? round1(n / CM_PER_IN) : round1(n));
}

/** Convert a typed length string (cm or in) -> canonical cm number (or null). */
export function displayToCm(value, lengthUnit) {
    const raw = String(value ?? '').trim().replace(',', '.');
    if (raw === '') return null;
    const n = Number(raw);
    if (!Number.isFinite(n)) return null;

    return isInch(lengthUnit) ? round1(n * CM_PER_IN) : round1(n);
}

/** Format a cm measurement with its unit label, e.g. "82 cm" or "32.3 in". */
export function formatLength(cm, lengthUnit) {
    if (cm == null || !Number.isFinite(Number(cm))) return '—';
    const inch = isInch(lengthUnit);
    const val = inch ? round1(Number(cm) / CM_PER_IN) : round1(Number(cm));

    return `${val} ${inch ? 'in' : 'cm'}`;
}

/** Split height in cm into { ft, inches } strings for ft/in inputs. */
export function cmToFeetInches(cm) {
    if (cm == null || cm === '') return { ft: '', inches: '' };
    const n = Number(cm);
    if (!Number.isFinite(n) || n <= 0) return { ft: '', inches: '' };

    const totalIn = Math.round(n / CM_PER_IN);
    const ft = Math.floor(totalIn / 12);
    const inches = totalIn % 12;

    return { ft: String(ft), inches: String(inches) };
}

/** Combine { ft, inches } strings into canonical cm (or null). */
export function feetInchesToCm(ft, inches) {
    const fRaw = String(ft ?? '').trim();
    const iRaw = String(inches ?? '').trim();
    if (fRaw === '' && iRaw === '') return null;

    const f = fRaw === '' ? 0 : Number(fRaw);
    const i = iRaw === '' ? 0 : Number(iRaw.replace(',', '.'));
    if (!Number.isFinite(f) || !Number.isFinite(i)) return null;

    return round1((f * 12 + i) * CM_PER_IN);
}

/** Format height for display, e.g. "175 cm" or "5' 9\"". */
export function formatHeight(cm, heightUnit) {
    if (cm == null || !Number.isFinite(Number(cm))) return '—';
    if (!isFeetIn(heightUnit)) return `${round1(Number(cm))} cm`;

    const { ft, inches } = cmToFeetInches(cm);

    return `${ft}' ${inches}"`;
}

/** Format workout volume (stored in kg) in the chosen weight unit. */
export function formatVolume(volumeKg, weightUnit) {
    if (volumeKg == null || !Number.isFinite(Number(volumeKg))) return '0';
    const lb = isLb(weightUnit);
    const val = lb ? Math.round(Number(volumeKg) * KG_TO_LB) : Math.round(Number(volumeKg));

    return `${val.toLocaleString()} ${lb ? 'lb' : 'kg'}`;
}

/** Hook returning the signed-in user's independent unit preferences. */
export function useUnits() {
    const { user } = useAuth();
    const fallbackImperial = user?.unit_system === 'imperial';

    const weightUnit = user?.units?.weight ?? (fallbackImperial ? 'lb' : 'kg');
    const heightUnit = user?.units?.height ?? (fallbackImperial ? 'ft_in' : 'cm');
    const lengthUnit = user?.units?.length ?? (fallbackImperial ? 'in' : 'cm');

    return {
        weightUnit,
        heightUnit,
        lengthUnit,
        isWeightLb: weightUnit === 'lb',
        isHeightFt: heightUnit === 'ft_in',
        isLengthIn: lengthUnit === 'in',
    };
}
