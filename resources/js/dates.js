// Dates are plain "YYYY-MM-DD" strings in the customer's own timezone (their phone's clock),
// so a meal logged at 11:30 pm lands on the right day no matter where the server is.

export function toStr(d) {
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');

    return `${d.getFullYear()}-${m}-${day}`;
}

export const todayStr = () => toStr(new Date());

const parse = (str) => {
    const [y, m, d] = str.split('-').map(Number);

    return new Date(y, m - 1, d);
};

export function addDays(str, n) {
    const d = parse(str);
    d.setDate(d.getDate() + n);

    return toStr(d);
}

export const isDateStr = (s) => typeof s === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(s) && !Number.isNaN(parse(s).getTime());

export function prettyDate(str) {
    const today = todayStr();
    if (str === today) return 'Today';
    if (str === addDays(today, -1)) return 'Yesterday';
    if (str === addDays(today, 1)) return 'Tomorrow';

    return parse(str).toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short' });
}

/** "just now", "5 min ago", "3 days ago", or a date for older ones. */
export function timeAgo(iso) {
    if (!iso) return 'never';

    const s = Math.max(0, (Date.now() - new Date(iso).getTime()) / 1000);
    if (s < 60) return 'just now';
    if (s < 3600) return `${Math.floor(s / 60)} min ago`;
    if (s < 86400) return `${Math.floor(s / 3600)} h ago`;

    const d = Math.floor(s / 86400);

    return d < 30 ? `${d} day${d === 1 ? '' : 's'} ago` : new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
}

export const weekdayShort = (str) => parse(str).toLocaleDateString(undefined, { weekday: 'short' });

export const shortDate = (str) => parse(str).toLocaleDateString(undefined, { day: 'numeric', month: 'short' });

export const weekdayLetter = (str) => parse(str).toLocaleDateString(undefined, { weekday: 'narrow' });

export const MEALS = [
    ['breakfast', 'Breakfast'],
    ['lunch', 'Lunch'],
    ['dinner', 'Dinner'],
    ['snack', 'Snacks'],
];

/** A sensible guess for which meal the customer is logging right now. */
export function defaultMeal() {
    const h = new Date().getHours();

    if (h < 10) return 'breakfast';
    if (h < 15) return 'lunch';
    if (h < 18) return 'snack';

    return 'dinner';
}
