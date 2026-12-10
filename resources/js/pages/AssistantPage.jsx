import { useCallback, useEffect, useRef, useState } from 'react';
import { api, ApiError } from '../api';
import AssistantProfileForm from '../AssistantProfileForm';
import { Icon } from '../icons';
import { Notice, Screen } from '../ui';

const SpeechRecognition = typeof window !== 'undefined' ? window.SpeechRecognition || window.webkitSpeechRecognition : undefined;

// Voice typing languages. The assistant answers in whatever language the question is in.
const VOICE_LANGS = [
    ['en-US', 'English', 'EN'],
    ['si-LK', 'සිංහල', 'සිං'],
    ['ta-LK', 'தமிழ்', 'த'],
];

const STARTERS = [
    'What should I eat before a workout?',
    'How can I lose belly fat?',
    'Give me a simple beginner workout',
    'How much protein do I need?',
];

const VOICE_ERRORS = {
    'not-allowed': 'The microphone is blocked. Allow it in your browser settings to talk to the assistant.',
    'service-not-allowed': 'The microphone is blocked. Allow it in your browser settings to talk to the assistant.',
    'no-speech': "I didn't hear anything. Tap the microphone and try again.",
    'audio-capture': 'No microphone was found on this device.',
    network: 'Voice typing needs an internet connection.',
    'language-not-supported': 'This browser cannot understand that language by voice. Try another language, or type.',
};

function readStored(key, fallback, allowed) {
    try {
        const v = localStorage.getItem(key);

        return allowed.includes(v) ? v : fallback;
    } catch {
        return fallback;
    }
}

function Bubble({ message }) {
    const mine = message.role === 'user';

    return (
        <div className={`flex ${mine ? 'justify-end' : 'justify-start'}`}>
            <div
                className={`max-w-[85%] whitespace-pre-wrap break-words rounded-3xl px-4 py-3 text-[15px] leading-relaxed ${
                    mine ? 'rounded-br-lg bg-accent text-accent-fg' : 'rounded-bl-lg bg-surface text-fg shadow-sm shadow-black/5'
                }`}
            >
                {message.content}
            </div>
        </div>
    );
}

function Typing() {
    return (
        <div className="flex justify-start" aria-label="The assistant is typing" role="status">
            <div className="flex gap-1.5 rounded-3xl rounded-bl-lg bg-surface px-4 py-4 shadow-sm shadow-black/5">
                {[0, 1, 2].map((i) => (
                    <span key={i} className="size-2 animate-bounce rounded-full bg-faint" style={{ animationDelay: `${i * 0.15}s` }} />
                ))}
            </div>
        </div>
    );
}

export default function AssistantPage() {
    const [messages, setMessages] = useState(null);
    const [text, setText] = useState('');
    const [sending, setSending] = useState(false);
    const [error, setError] = useState(null);
    const [remaining, setRemaining] = useState(null);
    const [listening, setListening] = useState(false);
    const [voiceLang, setVoiceLang] = useState(() => readStored('voiceLang', 'en-US', VOICE_LANGS.map(([k]) => k)));
    const [profile, setProfile] = useState(undefined); // undefined = loading, null = not answered yet
    const [prefill, setPrefill] = useState(null);
    const [editing, setEditing] = useState(false);

    const endRef = useRef(null);
    const inputRef = useRef(null);
    const recRef = useRef(null);
    const baseRef = useRef('');

    useEffect(() => {
        api('/assistant')
            .then((r) => {
                setMessages(r.messages);
                setRemaining(r.remaining_today);
                setProfile(r.profile);
                setPrefill(r.prefill);
            })
            .catch((e) => {
                setMessages([]);
                setError(e.message || 'Could not load the chat.');
            });

        return () => recRef.current?.abort();
    }, []);

    useEffect(() => {
        endRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });
    }, [messages, sending]);

    // The box grows with the text, up to about four lines.
    useEffect(() => {
        const el = inputRef.current;
        if (!el) return;
        el.style.height = 'auto';
        el.style.height = `${Math.min(el.scrollHeight, 112)}px`;
    }, [text]);

    const send = useCallback(
        async (raw) => {
            const question = (raw ?? text).trim();
            if (!question || sending) return;

            recRef.current?.stop();
            setError(null);
            setSending(true);
            setText('');

            const temp = { id: `tmp-${Date.now()}`, role: 'user', content: question };
            setMessages((m) => [...(m ?? []), temp]);

            try {
                const data = await api('/assistant', { method: 'POST', body: { message: question } });

                setMessages((m) => [...m.filter((x) => x.id !== temp.id), ...data.messages]);
                setRemaining(data.remaining_today);
            } catch (err) {
                // Put the question back so nothing typed or spoken is lost.
                setMessages((m) => m.filter((x) => x.id !== temp.id));
                setText(question);
                if (err instanceof ApiError && err.code === 'profile_required') setProfile(null);
                setError(err instanceof ApiError ? err.message : 'Something went wrong. Please try again.');
            } finally {
                setSending(false);
            }
        },
        [text, sending],
    );

    function toggleListening() {
        if (listening) {
            recRef.current?.stop();

            return;
        }

        setError(null);
        baseRef.current = text ? `${text.trimEnd()} ` : '';

        const rec = new SpeechRecognition();
        rec.lang = voiceLang;
        rec.interimResults = true;
        rec.continuous = false;
        rec.onresult = (e) => setText(baseRef.current + [...e.results].map((r) => r[0].transcript).join(''));
        rec.onerror = (e) => e.error !== 'aborted' && setError(VOICE_ERRORS[e.error] ?? 'Voice typing did not work. You can type instead.');
        rec.onend = () => setListening(false);

        try {
            rec.start();
            recRef.current = rec;
            setListening(true);
        } catch {
            setError('Voice typing did not work. You can type instead.');
        }
    }

    // One small button cycles English -> සිංහල -> தமிழ் (a dropdown would eat the space for the question).
    function nextLang() {
        const next = VOICE_LANGS[(VOICE_LANGS.findIndex(([k]) => k === voiceLang) + 1) % VOICE_LANGS.length][0];

        setVoiceLang(next);

        try {
            localStorage.setItem('voiceLang', next);
        } catch {
            /* the choice just is not remembered */
        }
    }

    async function clearChat() {
        if (!window.confirm('Start a new chat? The old messages will be deleted.')) return;

        try {
            await api('/assistant', { method: 'DELETE' });
            setMessages([]);
            setError(null);
        } catch (err) {
            setError(err.message || 'Could not clear the chat.');
        }
    }

    const empty = messages !== null && messages.length === 0;
    const [, langName, langShort] = VOICE_LANGS.find(([k]) => k === voiceLang);

    // Before the first chat (or when editing), only the questions are shown.
    if (profile === null || editing) {
        return (
            <Screen title="Assistant" className="pt-4" footer={null}>
                <AssistantProfileForm
                    initial={profile ?? prefill}
                    editing={editing}
                    onSaved={(saved) => {
                        setProfile(saved);
                        setEditing(false);
                        setError(null);
                        window.scrollTo(0, 0);
                    }}
                    onCancel={() => setEditing(false)}
                />
            </Screen>
        );
    }

    return (
        <Screen
            title="Assistant"
            className="pt-4"
            footer={null}
        >
            {profile && (
                <div className="-mt-3 mb-4 flex justify-end gap-4">
                    <button type="button" onClick={() => setEditing(true)} className="text-sm text-muted underline hover:text-fg">
                        My details
                    </button>
                    {messages && messages.length > 0 && (
                        <button type="button" onClick={clearChat} className="text-sm text-muted underline hover:text-fg">
                            New chat
                        </button>
                    )}
                </div>
            )}

            {(messages === null || profile === undefined) && !error && <p className="text-muted">Loading…</p>}

            {empty && profile && (
                <div className="mb-4 rounded-3xl bg-tint-lilac p-5">
                    <h2 className="text-lg font-semibold text-fg">Hi! Ask me about fitness and food.</h2>
                    <p className="mt-1 text-sm text-muted">
                        Type, or tap the microphone and speak. You can ask in English, සිංහල or தமிழ் and I will answer in the same language.
                    </p>
                    <div className="mt-4 flex flex-wrap gap-2">
                        {STARTERS.map((s) => (
                            <button key={s} type="button" onClick={() => send(s)} className="rounded-full bg-surface px-3.5 py-2 text-left text-sm font-medium text-fg shadow-sm shadow-black/5 ring-1 ring-line hover:bg-surface-2">
                                {s}
                            </button>
                        ))}
                    </div>
                </div>
            )}

            <div className="space-y-3 pb-32">
                {messages?.map((m) => <Bubble key={m.id} message={m} />)}
                {sending && <Typing />}
                {error && <Notice tone="error">{error}</Notice>}
                <p className="pt-2 text-center text-xs text-faint">
                    AI answers are general guidance, not medical advice.
                    {remaining !== null && remaining <= 10 && ` ${remaining} question${remaining === 1 ? '' : 's'} left today.`}
                </p>
                <div ref={endRef} />
            </div>

            {/* Sits just above the tab bar. */}
            {profile && <form
                onSubmit={(e) => {
                    e.preventDefault();
                    send();
                }}
                className="fixed inset-x-0 bottom-[calc(var(--tabbar,0px)+0.375rem)] z-30 mx-auto max-w-md px-4 pb-3"
            >
                <div className="flex items-end gap-2 rounded-[1.75rem] bg-surface p-2 shadow-lg shadow-black/10 ring-1 ring-line">
                    {SpeechRecognition && (
                        <div className="flex shrink-0 items-center gap-1 pl-1">
                            <button
                                type="button"
                                onClick={nextLang}
                                disabled={listening}
                                aria-label={`Voice language: ${langName}. Tap to change.`}
                                title={`Voice language: ${langName}`}
                                className="flex h-10 min-w-10 items-center justify-center rounded-full bg-surface-2 px-2 text-xs font-bold text-fg transition hover:bg-line disabled:opacity-50"
                            >
                                {langShort}
                            </button>
                            <button
                                type="button"
                                onClick={toggleListening}
                                aria-label={listening ? 'Stop listening' : 'Speak your question'}
                                aria-pressed={listening}
                                className={`flex size-10 items-center justify-center rounded-full transition ${listening ? 'animate-pulse bg-danger text-white' : 'bg-surface-2 text-fg hover:bg-line'}`}
                            >
                                <Icon name="mic" size={18} />
                            </button>
                        </div>
                    )}

                    <textarea
                        ref={inputRef}
                        value={text}
                        onChange={(e) => setText(e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter' && !e.shiftKey) {
                                e.preventDefault();
                                send();
                            }
                        }}
                        rows={1}
                        maxLength={1000}
                        placeholder={listening ? 'Listening…' : 'Ask me anything…'}
                        aria-label="Your question"
                        className="max-h-28 min-h-10 flex-1 resize-none bg-transparent px-2 py-2.5 text-base text-fg outline-none placeholder:text-faint"
                    />

                    <button
                        type="submit"
                        disabled={!text.trim() || sending}
                        aria-label="Send"
                        className="flex size-10 shrink-0 items-center justify-center rounded-full bg-accent text-accent-fg transition hover:opacity-90 disabled:opacity-35"
                    >
                        <Icon name="send" size={18} />
                    </button>
                </div>
            </form>}
        </Screen>
    );
}
