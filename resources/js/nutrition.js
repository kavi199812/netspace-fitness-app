// Small helpers shared by the photo scan and the "type what you ate" calculator.

export const round = (n, d) => Math.round(n * 10 ** d) / 10 ** d;

export const CONFIDENCE_STYLE = {
    high: 'bg-fg/10 text-fg',
    medium: 'bg-warn/15 text-warn',
    low: 'bg-danger/15 text-danger',
};

/** Pastel card colors, taken in turns so a list of foods looks lively. */
export const CARD_TINTS = ['bg-tint-peach', 'bg-tint-lilac', 'bg-tint-mint'];

/** One AI result item -> an editable row (the grams can change, the macros follow). */
export const toRow = (i) => ({ name: i.name, confidence: i.confidence, base: i, grams: i.portion_grams });

/** Portions are edited in grams; macros scale linearly from what the AI estimated. */
export function scaled(item) {
    const ratio = item.base.portion_grams > 0 ? item.grams / item.base.portion_grams : 1;

    return {
        name: item.name,
        portion_grams: round(item.grams, 1),
        calories: Math.round(item.base.calories * ratio),
        protein_g: round(item.base.protein_g * ratio, 1),
        carbs_g: round(item.base.carbs_g * ratio, 1),
        fat_g: round(item.base.fat_g * ratio, 1),
    };
}

export function sumRows(rows) {
    return rows.reduce(
        (t, r) => ({
            calories: t.calories + r.calories,
            protein_g: t.protein_g + r.protein_g,
            carbs_g: t.carbs_g + r.carbs_g,
            fat_g: t.fat_g + r.fat_g,
        }),
        { calories: 0, protein_g: 0, carbs_g: 0, fat_g: 0 },
    );
}
