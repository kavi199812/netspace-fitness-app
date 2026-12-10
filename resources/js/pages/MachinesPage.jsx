import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, ApiError } from '../api';
import { useAuth } from '../auth';
import ExerciseInfoButton from '../ExerciseInfo';
import { Icon } from '../icons';
import { compressImage, framesFromVideo } from '../image';
import { youtubeQueryUrl } from '../video';
import { Button, Notice, Screen } from '../ui';

const MAX_PHOTOS = 3;

let nextId = 1;

const Card = ({ tint = 'bg-surface shadow-sm shadow-black/5', title, children }) => (
    <section className={`mb-4 rounded-3xl p-5 ${tint}`}>
        {title && <h2 className="mb-3 font-semibold text-fg">{title}</h2>}
        {children}
    </section>
);

function Chips({ items, strong = false }) {
    return (
        <div className="flex flex-wrap gap-2">
            {items.map((m) => (
                <span key={m} className={`rounded-full px-3 py-1 text-sm font-medium ${strong ? 'bg-brand text-brand-fg' : 'bg-surface-2 text-fg'}`}>
                    {m}
                </span>
            ))}
        </div>
    );
}

/** The AI's explanation of one machine. */
function GuideView({ guide, onBack }) {
    return (
        <>
            <div className="mb-4 rounded-3xl bg-mint p-5 text-mint-fg [--fg:#16241a] [--muted:#41563f]">
                <div className="mb-1 text-xs font-medium uppercase tracking-wide text-muted">Machine guide</div>
                <h2 className="text-2xl font-bold text-fg">{guide.machine_name}</h2>
                <p className="mt-2 text-sm text-fg">{guide.summary}</p>
                {guide.confidence === 'low' && <p className="mt-2 text-sm font-medium text-fg">Not 100% sure this is the right machine. Check the label on it.</p>}
            </div>

            <Card title="Muscles it works">
                {guide.primary_muscles.length > 0 && (
                    <>
                        <div className="mb-2 text-xs text-muted">Main</div>
                        <Chips items={guide.primary_muscles} strong />
                    </>
                )}
                {guide.secondary_muscles.length > 0 && (
                    <>
                        <div className="mb-2 mt-4 text-xs text-muted">Also helps</div>
                        <Chips items={guide.secondary_muscles} />
                    </>
                )}
            </Card>

            <Card title="How to use it">
                <ol className="space-y-3">
                    {guide.how_to_use.map((step, i) => (
                        <li key={i} className="flex gap-3">
                            <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-accent text-xs font-bold text-accent-fg">{i + 1}</span>
                            <span className="text-fg">{step}</span>
                        </li>
                    ))}
                </ol>
            </Card>

            {(guide.setup_tips.length > 0 || guide.suggested_sets_reps) && (
                <Card tint="bg-tint-lilac" title="Set it up for you">
                    {guide.setup_tips.length > 0 && (
                        <ul className="list-disc space-y-1.5 pl-5 text-fg marker:text-muted">
                            {guide.setup_tips.map((t, i) => <li key={i}>{t}</li>)}
                        </ul>
                    )}
                    {guide.suggested_sets_reps && (
                        <p className="mt-3 text-sm text-muted">
                            Good starting point: <span className="font-semibold text-fg">{guide.suggested_sets_reps}</span>
                        </p>
                    )}
                </Card>
            )}

            {guide.common_mistakes.length > 0 && (
                <Card tint="bg-tint-peach" title="Common mistakes">
                    <ul className="list-disc space-y-1.5 pl-5 text-fg marker:text-muted">
                        {guide.common_mistakes.map((t, i) => <li key={i}>{t}</li>)}
                    </ul>
                </Card>
            )}

            {guide.safety.length > 0 && (
                <Notice tone="warn">
                    <div className="mb-1 font-semibold">Stay safe</div>
                    <ul className="list-disc space-y-1 pl-5">
                        {guide.safety.map((t, i) => <li key={i}>{t}</li>)}
                    </ul>
                </Notice>
            )}

            {guide.exercises.length > 0 && (
                <>
                    <h2 className="mb-3 mt-6 text-lg font-semibold text-fg">Exercises to try</h2>
                    <ul className="mb-4 space-y-3">
                        {guide.exercises.map((ex, i) => (
                            <li key={i} className="rounded-3xl bg-surface p-5 shadow-sm shadow-black/5">
                                <div className="font-semibold text-fg">{ex.name}</div>
                                <p className="mt-1 text-sm text-muted">{ex.how}</p>
                                <div className="mt-3 flex flex-wrap gap-2">
                                    <a
                                        href={youtubeQueryUrl(ex.search_query)}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="inline-flex items-center gap-2 rounded-full bg-accent px-4 py-2 text-sm font-semibold text-accent-fg hover:opacity-90"
                                    >
                                        ▶ Watch videos ↗
                                    </a>
                                    {ex.library && <ExerciseInfoButton exercise={ex.library} label="Steps in the app" />}
                                </div>
                            </li>
                        ))}
                    </ul>
                </>
            )}

            <p className="mb-4 text-xs text-faint">
                General guidance made by AI, not a personal training plan. Start light, keep good form, and stop if something hurts. Ask a gym trainer if you are unsure.
            </p>

            <Button onClick={onBack} className="w-full">
                Scan another machine
            </Button>
        </>
    );
}

export default function MachinesPage() {
    const { user, setUser } = useAuth();
    const cameraRef = useRef(null);
    const galleryRef = useRef(null);

    const [shots, setShots] = useState([]); // { id, blob, url }
    const [phase, setPhase] = useState('pick'); // pick | working | result
    const [guide, setGuide] = useState(null);
    const [recent, setRecent] = useState(null);
    const [error, setError] = useState(null);
    const [reading, setReading] = useState(false);

    const noCredits = !user.is_admin && user.scan_credits < 1;

    const loadRecent = () =>
        api('/machine-guides')
            .then((r) => setRecent(r.guides))
            .catch(() => setRecent([])); // the list is a nice extra, not essential

    useEffect(() => {
        loadRecent();
    }, []);

    // Free the preview URLs when the page closes.
    const shotsRef = useRef(shots);
    shotsRef.current = shots;
    useEffect(() => () => shotsRef.current.forEach((s) => URL.revokeObjectURL(s.url)), []);

    function addBlobs(blobs) {
        setShots((current) => {
            const room = MAX_PHOTOS - current.length;
            const added = blobs.slice(0, Math.max(0, room)).map((blob) => ({ id: nextId++, blob, url: URL.createObjectURL(blob) }));

            return [...current, ...added];
        });
    }

    async function onPick(e) {
        const files = [...(e.target.files ?? [])];
        e.target.value = ''; // allow picking the same file again
        if (files.length === 0) return;

        setError(null);
        setReading(true);

        try {
            const blobs = [];

            for (const file of files) {
                if (file.type.startsWith('video/')) {
                    blobs.push(...(await framesFromVideo(file)));
                } else {
                    blobs.push(await compressImage(file));
                }
            }

            addBlobs(blobs);
        } catch (err) {
            setError(err.message || 'Could not read that file.');
        } finally {
            setReading(false);
        }
    }

    function removeShot(id) {
        const gone = shots.find((s) => s.id === id);
        if (gone) URL.revokeObjectURL(gone.url);
        setShots(shots.filter((s) => s.id !== id));
    }

    function reset() {
        shots.forEach((s) => URL.revokeObjectURL(s.url));
        setShots([]);
        setGuide(null);
        setError(null);
        setPhase('pick');
        loadRecent();
    }

    async function analyze() {
        setError(null);
        setPhase('working');

        try {
            const form = new FormData();
            shots.forEach((s, i) => form.append('images[]', s.blob, `machine-${i + 1}.jpg`));

            const data = await api('/machine-guides', { method: 'POST', body: form });

            setUser({ ...user, scan_credits: data.scan_credits });
            setGuide(data.guide);
            setPhase('result');
        } catch (err) {
            if (err instanceof ApiError && err.status === 402) setUser({ ...user, scan_credits: 0 });
            setError(err.message || 'Something went wrong.');
            setPhase('pick');
        }
    }

    async function openRecent(id) {
        setError(null);
        setPhase('working');

        try {
            const data = await api(`/machine-guides/${id}`);
            setGuide(data.guide);
            setPhase('result');
        } catch (err) {
            setError(err.message || 'Could not open that guide.');
            setPhase('pick');
        }
    }

    return (
        <Screen title="Machine guide" footer={<Link to="/" className="underline">← Main menu</Link>}>
            {phase === 'working' && (
                <div className="py-10 text-center">
                    <div className="mx-auto mb-4 flex justify-center gap-2">
                        {shots.map((s) => (
                            <img key={s.id} src={s.url} alt="" className="size-20 rounded-2xl object-cover" />
                        ))}
                    </div>
                    <p className="animate-pulse text-muted">Looking at the machine…</p>
                </div>
            )}

            {phase === 'result' && guide && <GuideView guide={guide} onBack={reset} />}

            {phase === 'pick' && (
                <>
                    {error && <Notice tone="error">{error}</Notice>}

                    <div className="mb-5 rounded-3xl bg-tint-lilac p-5">
                        <p className="mb-4 text-fg">
                            Not sure how to use a machine at the gym? Take a photo (or a few, or a short video) and the AI tells you which muscles it works, how to use it, and which exercises and videos to try.
                        </p>

                        {/* One input opens the camera directly on phones, the other the photo and video library. */}
                        <input ref={cameraRef} type="file" accept="image/*" capture="environment" className="hidden" onChange={onPick} />
                        <input ref={galleryRef} type="file" accept="image/*,video/*" multiple className="hidden" onChange={onPick} />

                        {shots.length > 0 && (
                            <ul className="mb-4 flex gap-3">
                                {shots.map((s) => (
                                    <li key={s.id} className="relative">
                                        <img src={s.url} alt="Machine photo" className="size-24 rounded-2xl object-cover" />
                                        <button
                                            type="button"
                                            aria-label="Remove this photo"
                                            onClick={() => removeShot(s.id)}
                                            className="absolute -right-2 -top-2 flex size-6 items-center justify-center rounded-full bg-surface text-xs text-fg shadow ring-1 ring-line"
                                        >
                                            ✕
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}

                        {reading && <p className="mb-3 animate-pulse text-sm text-muted">Preparing…</p>}

                        {noCredits ? (
                            <Notice tone="warn">You have no scan credits left.</Notice>
                        ) : (
                            <div className="flex flex-col gap-3">
                                {shots.length < MAX_PHOTOS && (
                                    <div className="flex gap-3">
                                        <Button type="button" variant={shots.length ? 'secondary' : 'primary'} onClick={() => cameraRef.current.click()} className="flex-1">
                                            <Icon name="scan" size={18} className="mr-2 inline align-[-0.25em]" />
                                            {shots.length ? 'Add photo' : 'Take a photo'}
                                        </Button>
                                        <Button type="button" variant="secondary" onClick={() => galleryRef.current.click()} className="flex-1">
                                            Photos / video
                                        </Button>
                                    </div>
                                )}
                                {shots.length > 0 && (
                                    <Button type="button" onClick={analyze} className="w-full">
                                        Show me how to use it
                                    </Button>
                                )}
                            </div>
                        )}

                        <p className="mt-3 text-xs text-muted">
                            Up to {MAX_PHOTOS} photos of the same machine, or one short video. {user.is_admin ? 'Admin: free.' : `Credits left: ${user.scan_credits} (one per guide; failed ones are refunded).`}
                        </p>
                    </div>

                    {recent && recent.length > 0 && (
                        <>
                            <h2 className="mb-3 text-lg font-semibold text-fg">Your recent machines</h2>
                            <ul className="space-y-3">
                                {recent.map((r) => (
                                    <li key={r.id}>
                                        <button type="button" onClick={() => openRecent(r.id)} className="flex w-full items-center justify-between gap-3 rounded-2xl bg-surface px-4 py-3 text-left shadow-sm shadow-black/5 hover:shadow-md">
                                            <span>
                                                <span className="block font-semibold text-fg">{r.machine_name}</span>
                                                <span className="text-xs text-muted">{r.primary_muscles.join(' · ')}</span>
                                            </span>
                                            <Icon name="chevron-right" size={18} className="shrink-0 text-muted" />
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </>
            )}
        </Screen>
    );
}
