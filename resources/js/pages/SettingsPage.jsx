import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, ApiError } from '../api';
import AdminNav from '../AdminNav';
import { Button, Field, Notice, Screen } from '../ui';

const SOURCE_TEXT = {
    admin: 'Saved here in the admin panel',
    env: "From the server's .env file (saving a key here overrides it)",
};

export default function SettingsPage() {
    const [data, setData] = useState(null);
    const [loadError, setLoadError] = useState(null);
    const [apiKey, setApiKey] = useState('');
    const [note, setNote] = useState(null); // { tone, text }
    const [keyError, setKeyError] = useState(null);
    const [credits, setCredits] = useState('');
    const [creditsError, setCreditsError] = useState(null);
    const [busy, setBusy] = useState(null); // 'save' | 'test' | 'remove' | 'model' | 'credits'

    const load = useCallback(async () => {
        try {
            setData(await api('/admin/settings'));
        } catch (e) {
            setLoadError(e instanceof ApiError ? e.message : 'Could not load settings.');
        }
    }, []);

    useEffect(() => {
        load();
    }, [load]);

    useEffect(() => {
        if (data) setCredits(String(data.initial_credits));
    }, [data]);

    async function run(name, fn) {
        setBusy(name);
        setNote(null);
        setKeyError(null);

        try {
            await fn();
        } catch (e) {
            if (e instanceof ApiError && e.errors.anthropic_api_key) setKeyError(e.errors.anthropic_api_key[0]);
            else if (e instanceof ApiError && e.errors.initial_credits) setCreditsError('Enter a whole number from 0 to 1000.');
            else setNote({ tone: 'error', text: e.message || 'Something went wrong.' });
        } finally {
            setBusy(null);
        }
    }

    const saveKey = (e) => {
        e.preventDefault();
        run('save', async () => {
            setData(await api('/admin/settings', { method: 'PUT', body: { anthropic_api_key: apiKey.trim() } }));
            setApiKey(''); // the key is never kept in the page after saving
            setNote({ tone: 'info', text: 'Key saved. Press "Test key" to check it works.' });
        });
    };

    const testKey = () =>
        run('test', async () => {
            const res = await api('/admin/settings/test-key', { method: 'POST' });
            setNote({ tone: 'info', text: `✓ ${res.message}` });
        });

    const removeKey = () => {
        if (!window.confirm('Remove the key saved in the admin panel?')) return;
        run('remove', async () => {
            setData(await api('/admin/settings', { method: 'PUT', body: { remove_key: true } }));
            setNote({ tone: 'info', text: 'Saved key removed.' });
        });
    };

    const changeModel = (model) =>
        run('model', async () => {
            setData(await api('/admin/settings', { method: 'PUT', body: { model } }));
            setNote({ tone: 'info', text: 'Model updated.' });
        });

    const saveCredits = (e) => {
        e.preventDefault();
        setCreditsError(null);
        run('credits', async () => {
            setData(await api('/admin/settings', { method: 'PUT', body: { initial_credits: credits === '' ? null : Number(credits) } }));
            setNote({ tone: 'info', text: 'Saved. New customers will get this many free credits.' });
        });
    };

    const toggleOrderId = (required) =>
        run('orderid', async () => {
            setData(await api('/admin/settings', { method: 'PUT', body: { require_order_id: required } }));
            setNote({
                tone: 'info',
                text: required
                    ? 'New customers must now send their Etsy order ID and wait for your approval.'
                    : 'Free access is on: new customers get in straight away with the free credits.',
            });
        });

    const footer = <Link to="/" className="underline">← Main menu</Link>;

    if (loadError) return <Screen title="Settings" footer={footer}><AdminNav /><Notice tone="error">{loadError}</Notice></Screen>;
    if (!data) return <Screen title="Settings" footer={footer}><AdminNav /><p className="text-muted">Loading…</p></Screen>;

    const { anthropic, scanner_driver } = data;
    const models = anthropic.models[anthropic.model] ? anthropic.models : { ...anthropic.models, [anthropic.model]: `${anthropic.model} (from .env)` };

    return (
        <Screen title="Settings" footer={footer}>
            <AdminNav />
            {scanner_driver === 'mock' && (
                <Notice tone="warn">
                    This server is in <strong>mock</strong> mode (SCAN_DRIVER=mock in .env): scans return sample plates and the key below is not used. Set
                    SCAN_DRIVER=claude to use real scans.
                </Notice>
            )}

            <h2 className="mb-2 text-lg font-semibold text-fg">Claude API key</h2>

            {anthropic.key_set ? (
                <div className="mb-4 rounded-2xl border border-line bg-surface p-4 text-sm">
                    <div className="text-muted">
                        Key in use: <span className="font-mono text-fg">sk-ant-{anthropic.key_hint}</span>
                    </div>
                    <div className="mt-1 text-muted">{SOURCE_TEXT[anthropic.key_source]}</div>
                </div>
            ) : (
                <Notice tone="warn">No API key set. Scans will not work until you add one.</Notice>
            )}

            <form onSubmit={saveKey}>
                <Field
                    label={anthropic.key_set ? 'Replace key' : 'Paste your key'}
                    type="password"
                    autoComplete="off"
                    spellCheck={false}
                    placeholder="sk-ant-…"
                    value={apiKey}
                    onChange={(e) => setApiKey(e.target.value)}
                    error={keyError}
                />
                <Button type="submit" busy={busy === 'save'} disabled={!apiKey.trim()} className="w-full">
                    Save key
                </Button>
            </form>

            <div className="mt-3 flex gap-2">
                <Button variant="secondary" onClick={testKey} busy={busy === 'test'} disabled={!anthropic.key_set} className="flex-1">
                    Test key
                </Button>
                {anthropic.key_source === 'admin' && (
                    <Button variant="danger" onClick={removeKey} busy={busy === 'remove'} className="flex-1">
                        Remove saved key
                    </Button>
                )}
            </div>

            <p className="mt-3 text-xs text-faint">
                Stored encrypted on your server and never shown again after saving. Get a key at console.anthropic.com (billing must be set up
                there). &quot;Test key&quot; makes one tiny request that costs a fraction of a cent.
            </p>

            {note && (
                <div className="mt-4">
                    <Notice tone={note.tone}>{note.text}</Notice>
                </div>
            )}

            <h2 className="mb-2 mt-8 text-lg font-semibold text-fg">Scan model</h2>
            <select
                value={anthropic.model}
                onChange={(e) => changeModel(e.target.value)}
                disabled={busy === 'model'}
                className="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-base text-fg"
            >
                {Object.entries(models).map(([id, label]) => (
                    <option key={id} value={id}>
                        {label}
                    </option>
                ))}
            </select>

            <h2 className="mb-2 mt-8 text-lg font-semibold text-fg">New customers</h2>
            <label className="mb-2 flex cursor-pointer items-center justify-between gap-4 rounded-3xl bg-surface p-5 shadow-sm shadow-black/5">
                <span>
                    <span className="block font-semibold text-fg">Ask for Etsy order ID</span>
                    <span className="mt-1 block text-sm text-muted">
                        {data.require_order_id
                            ? 'On: they send the order ID and you approve them under Requests.'
                            : 'Off: anyone who signs up gets in at once with the free credits.'}
                    </span>
                </span>
                <input
                    type="checkbox"
                    role="switch"
                    checked={data.require_order_id}
                    disabled={busy === 'orderid'}
                    onChange={(e) => toggleOrderId(e.target.checked)}
                    className="size-6 shrink-0 accent-[var(--brand)]"
                />
            </label>
            {!data.require_order_id && (
                <Notice tone="warn">
                    While this is off, anyone who finds your website can sign up and use AI credits that you pay for. Set a monthly spending limit at
                    console.anthropic.com.
                </Notice>
            )}

            <h2 className="mb-1 mt-8 text-lg font-semibold text-fg">Free credits</h2>
            <p className="mb-3 text-sm text-muted">
                How many AI scan credits each new customer gets {data.require_order_id ? 'when you approve their Etsy order' : 'when they sign up'} (given once). You can change any single customer later under Customers.
            </p>
            <form onSubmit={saveCredits} className="flex items-start gap-2">
                <div className="flex-1">
                    <Field label="Credits" inputMode="numeric" value={credits} onChange={(e) => setCredits(e.target.value)} error={creditsError} />
                </div>
                <Button type="submit" busy={busy === 'credits'} className="mt-7">
                    Save
                </Button>
            </form>
        </Screen>
    );
}
