import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { api, ApiError } from './api';
import { youtubeId, youtubeSearchUrl } from './video';
import { Button, Field, Notice } from './ui';
import { EQUIPMENT, label, MUSCLES } from './workouts';

const LINK = 'inline-flex items-center gap-2 rounded-full border border-line bg-surface px-4 py-2 text-sm font-semibold text-fg hover:border-faint';

function Video({ url, title }) {
    const id = youtubeId(url);

    if (!id) {
        return (
            <a href={url} target="_blank" rel="noopener noreferrer" className={LINK}>
                ▶ Open video ↗
            </a>
        );
    }

    return (
        <div className="aspect-video overflow-hidden rounded-xl border border-line bg-black">
            <iframe
                title={title}
                src={`https://www.youtube-nocookie.com/embed/${id}`}
                loading="lazy"
                allow="fullscreen; picture-in-picture"
                allowFullScreen
                referrerPolicy="strict-origin-when-cross-origin"
                sandbox="allow-scripts allow-same-origin allow-presentation allow-popups allow-popups-to-escape-sandbox"
                className="size-full"
            />
        </div>
    );
}

function EditOwn({ exercise, onSaved }) {
    const [videoUrl, setVideoUrl] = useState(exercise.video_url ?? '');
    const [howTo, setHowTo] = useState((exercise.steps ?? []).join('\n'));
    const [errors, setErrors] = useState({});
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(false);
    const [saved, setSaved] = useState(false);

    async function save(e) {
        e.preventDefault();
        setBusy(true);
        setError(null);
        setErrors({});
        setSaved(false);

        try {
            const res = await api(`/exercises/${exercise.id}`, { method: 'PATCH', body: { video_url: videoUrl.trim() || null, how_to: howTo } });
            onSaved(res.exercise);
            setSaved(true);
        } catch (err) {
            if (err instanceof ApiError && err.status === 422) setErrors(err.errors);
            else setError(err.message || 'Could not save.');
        } finally {
            setBusy(false);
        }
    }

    return (
        <form onSubmit={save} className="mt-2 rounded-2xl border border-line bg-surface p-4">
            <h3 className="mb-3 font-semibold text-fg">Your notes for this exercise</h3>
            {error && <Notice tone="error">{error}</Notice>}
            <Field
                label="Video link (optional)"
                placeholder="https://www.youtube.com/watch?v=…"
                inputMode="url"
                value={videoUrl}
                maxLength={255}
                onChange={(e) => setVideoUrl(e.target.value)}
                error={errors.video_url ? 'Paste the full link, starting with https://' : null}
            />
            <label className="mb-4 block">
                <span className="mb-1.5 block text-sm text-muted">How to do it (one step per line)</span>
                <textarea
                    rows={4}
                    maxLength={2000}
                    value={howTo}
                    onChange={(e) => setHowTo(e.target.value)}
                    className="w-full rounded-xl border border-line bg-bg px-3.5 py-2.5 text-fg outline-none placeholder:text-faint focus:border-fg"
                />
            </label>
            <Button type="submit" busy={busy} className="w-full">
                Save
            </Button>
            {saved && <p className="mt-2 text-center text-sm text-muted">Saved ✓</p>}
        </form>
    );
}

function Sheet({ exercise: base, coachVideo, onClose }) {
    const [exercise, setExercise] = useState(null);
    const [error, setError] = useState(null);
    const closeRef = useRef(null);

    useEffect(() => {
        api(`/exercises/${base.id}`)
            .then((r) => setExercise(r.exercise))
            .catch((e) => setError(e.message || 'Could not load the guide.'));
    }, [base.id]);

    const onCloseRef = useRef(onClose);
    onCloseRef.current = onClose;

    // Esc closes, the page behind does not scroll, and focus starts on the close button (once, when opened).
    useEffect(() => {
        const onKey = (e) => e.key === 'Escape' && onCloseRef.current();
        document.addEventListener('keydown', onKey);
        const previous = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        closeRef.current?.focus();

        return () => {
            document.removeEventListener('keydown', onKey);
            document.body.style.overflow = previous;
        };
    }, []);

    const e = exercise ?? base;
    const steps = exercise?.steps ?? [];
    const tips = exercise?.tips ?? [];
    const own = exercise?.custom;

    return (
        <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/60 sm:items-center" onClick={onClose} role="presentation">
            <div
                role="dialog"
                aria-modal="true"
                aria-label={`How to do ${e.name}`}
                onClick={(ev) => ev.stopPropagation()}
                className="max-h-[90dvh] w-full max-w-md overflow-y-auto rounded-t-3xl border border-line bg-bg p-5 shadow-2xl sm:rounded-3xl"
            >
                <div className="mb-4 flex items-start justify-between gap-3">
                    <div>
                        <h2 className="text-xl font-bold text-fg">{e.name}</h2>
                        <p className="text-sm text-muted">
                            {label(MUSCLES, e.muscle_group)} · {label(EQUIPMENT, e.equipment)}
                        </p>
                    </div>
                    <button ref={closeRef} onClick={onClose} aria-label="Close" className="rounded-full border border-line px-3 py-1 text-muted hover:text-fg">
                        ✕
                    </button>
                </div>

                {error && <Notice tone="error">{error}</Notice>}
                {!exercise && !error && <p className="text-muted">Loading…</p>}

                {coachVideo && (
                    <section className="mb-5">
                        <h3 className="mb-2 font-semibold text-fg">Your coach&apos;s video</h3>
                        <Video url={coachVideo} title={`Coach video: ${e.name}`} />
                    </section>
                )}

                {exercise?.video_url && (
                    <section className="mb-5">
                        <h3 className="mb-2 font-semibold text-fg">Video</h3>
                        <Video url={exercise.video_url} title={`Video: ${e.name}`} />
                    </section>
                )}

                {exercise && (
                    <>
                        <section className="mb-5">
                            <h3 className="mb-2 font-semibold text-fg">How to do it</h3>
                            {steps.length > 0 ? (
                                <ol className="list-decimal space-y-2 pl-5 text-fg marker:text-muted">
                                    {steps.map((s, i) => (
                                        <li key={i}>{s}</li>
                                    ))}
                                </ol>
                            ) : (
                                <p className="text-sm text-muted">No written steps yet.{own ? ' Add your own below.' : ''}</p>
                            )}
                        </section>

                        {tips.length > 0 && (
                            <section className="mb-5">
                                <h3 className="mb-2 font-semibold text-fg">Tips</h3>
                                <ul className="list-disc space-y-2 pl-5 text-fg marker:text-muted">
                                    {tips.map((t, i) => (
                                        <li key={i}>{t}</li>
                                    ))}
                                </ul>
                            </section>
                        )}
                    </>
                )}

                <a href={youtubeSearchUrl(e.name)} target="_blank" rel="noopener noreferrer" className={LINK}>
                    ▶ Watch a demo on YouTube ↗
                </a>

                {exercise && own && <EditOwn exercise={exercise} onSaved={setExercise} />}

                <p className="mt-5 text-xs text-faint">
                    General guidance only. Start light, keep good form, and stop if something hurts. Ask your coach if you are unsure.
                </p>
            </div>
        </div>
    );
}

/** A small "i" button that opens the how-to sheet. Pass `label` for a text button instead. */
export default function ExerciseInfoButton({ exercise, coachVideo = null, label: text = null }) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <button
                type="button"
                onClick={() => setOpen(true)}
                aria-label={`How to do ${exercise.name}`}
                title="How to do it"
                className={
                    text
                        ? 'inline-flex items-center gap-2 rounded-full border border-line bg-surface px-4 py-2 text-sm font-semibold text-fg hover:border-faint'
                        : 'inline-flex size-6 shrink-0 items-center justify-center rounded-full border border-line font-serif text-xs italic text-muted hover:border-fg hover:text-fg'
                }
            >
                {text ? `ⓘ ${text}` : 'i'}
            </button>
            {open && createPortal(<Sheet exercise={exercise} coachVideo={coachVideo} onClose={() => setOpen(false)} />, document.body)}
        </>
    );
}
