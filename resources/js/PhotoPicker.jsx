import { useRef, useState } from 'react';
import { compressImage } from './image';

const POSES = [
    ['front', 'Front'],
    ['side', 'Side'],
    ['back', 'Back'],
    ['other', 'Other'],
];

const MAX = 3;

let nextId = 1;

/**
 * Reusable private progress photo picker (up to 3 photos).
 * Compresses images client-side (stripping EXIF location metadata and keeping uploads fast).
 */
export default function PhotoPicker({ items, onChange, label = 'Add progress photos (optional)' }) {
    const inputRef = useRef(null);
    const [working, setWorking] = useState(false);
    const [note, setNote] = useState(null);

    async function handleFiles(e) {
        const picked = Array.from(e.target.files || []);
        e.target.value = '';
        if (!picked.length) return;

        const space = MAX - items.length;
        if (space <= 0) return;

        setWorking(true);
        setNote(null);

        try {
            const added = [];
            for (const file of picked.slice(0, space)) {
                const blob = await compressImage(file, 1280, 0.82);
                const preview = URL.createObjectURL(blob);
                const defaultPose = POSES[items.length + added.length]?.[0] || 'other';
                added.push({ id: nextId++, blob, preview, pose: defaultPose });
            }
            onChange([...items, ...added]);
        } catch {
            setNote('Could not read one of those images. Please try JPEG, PNG or WebP.');
        } finally {
            setWorking(false);
        }
    }

    function remove(id) {
        const target = items.find((i) => i.id === id);
        if (target?.preview) URL.revokeObjectURL(target.preview);
        onChange(items.filter((i) => i.id !== id));
    }

    function setPose(id, pose) {
        onChange(items.map((i) => (i.id === id ? { ...i, pose } : i)));
    }

    return (
        <div>
            <div className="mb-2 flex items-center justify-between gap-2">
                <span className="text-sm font-medium text-fg">{label}</span>
                <span className="text-xs text-muted">{items.length}/{MAX}</span>
            </div>
            <p className="mb-3 text-xs text-muted">
                100% private — stored securely and visible only to you.
            </p>

            {items.length > 0 && (
                <div className="mb-3 grid grid-cols-3 gap-2.5">
                    {items.map((item) => (
                        <div key={item.id} className="overflow-hidden rounded-2xl bg-surface-2">
                            <div className="relative aspect-[3/4] w-full">
                                <img src={item.preview} alt="" className="h-full w-full object-cover" />
                                <button
                                    type="button"
                                    onClick={() => remove(item.id)}
                                    aria-label="Remove photo"
                                    className="absolute right-1.5 top-1.5 flex size-6 items-center justify-center rounded-full bg-black/70 text-xs font-bold text-white hover:bg-black"
                                >
                                    ×
                                </button>
                            </div>
                            <select
                                value={item.pose}
                                onChange={(e) => setPose(item.id, e.target.value)}
                                aria-label="Photo pose"
                                className="w-full bg-surface-2 px-2 py-1.5 text-center text-xs font-medium text-fg outline-none"
                            >
                                {POSES.map(([key, text]) => (
                                    <option key={key} value={key}>{text}</option>
                                ))}
                            </select>
                        </div>
                    ))}
                </div>
            )}

            {items.length < MAX && (
                <>
                    <input
                        ref={inputRef}
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        multiple
                        onChange={handleFiles}
                        className="hidden"
                    />
                    <button
                        type="button"
                        disabled={working}
                        onClick={() => inputRef.current?.click()}
                        className="w-full rounded-2xl border border-dashed border-line bg-surface px-4 py-3 text-sm font-semibold text-fg transition hover:bg-surface-2 disabled:opacity-50"
                    >
                        {working ? 'Preparing photo…' : `+ Choose photo${items.length === 0 ? 's' : ''}`}
                    </button>
                </>
            )}

            {note && <p className="mt-2 text-xs text-danger">{note}</p>}
        </div>
    );
}
