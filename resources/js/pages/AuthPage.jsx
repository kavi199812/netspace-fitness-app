import { useState } from 'react';
import { ApiError } from '../api';
import { getRememberedEmail, useAuth } from '../auth';
import PinInput from '../PinInput';
import { Button, Field, Notice, Screen } from '../ui';
import VideoBackground from '../VideoBackground';

export default function AuthPage() {
    const { login, loginWithPin, register } = useAuth();
    const rememberedEmail = getRememberedEmail();

    const [mode, setMode] = useState(rememberedEmail ? 'login' : 'register');
    const [loginTab, setLoginTab] = useState('pin'); // 'pin' | 'password'

    const [form, setForm] = useState({ name: '', email: rememberedEmail, password: '', pin: '' });
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(false);

    const set = (key) => (e) => setForm((f) => ({ ...f, [key]: e.target.value }));

    function switchMode(next) {
        setMode(next);
        setError(null);
        setForm((f) => ({ ...f, pin: '', password: '' }));
    }

    function switchLoginTab(next) {
        setLoginTab(next);
        setError(null);
        setForm((f) => ({ ...f, pin: '' }));
    }

    async function submitPin(pin4) {
        if (busy) return;
        setBusy(true);
        setError(null);

        try {
            await loginWithPin(pin4, getRememberedEmail() || null);
        } catch (err) {
            setError(err instanceof ApiError ? err : new ApiError('Something went wrong.', 0));
            setForm((f) => ({ ...f, pin: '' }));
        } finally {
            setBusy(false);
        }
    }

    async function submit(e) {
        e.preventDefault();
        if (mode === 'login' && loginTab === 'pin') {
            if (form.pin.length === 4) await submitPin(form.pin);
            return;
        }

        setBusy(true);
        setError(null);

        try {
            if (mode === 'register') {
                if (form.pin.length !== 4) {
                    setError(new ApiError('Please choose a 4-digit PIN.', 422, { pin: ['Enter a 4-digit PIN.'] }));
                    setBusy(false);
                    return;
                }
                await register(form.name, form.email, form.password, form.pin);
            } else {
                await login(form.email, form.password);
            }
        } catch (err) {
            setError(err instanceof ApiError ? err : new ApiError('Something went wrong.', 0));
        } finally {
            setBusy(false);
        }
    }

    return (
        <>
            <VideoBackground src="/media/login-bg.mp4" />
            <Screen
                className="pt-10"
                footer={
                    mode === 'register' ? (
                        <>
                            Already have an account?{' '}
                            <button type="button" className="text-fg underline" onClick={() => switchMode('login')}>
                                Sign in
                            </button>
                        </>
                    ) : (
                        <>
                            New here?{' '}
                            <button type="button" className="text-fg underline" onClick={() => switchMode('register')}>
                                Create an account
                            </button>
                        </>
                    )
                }
            >
                {/* A frosted card keeps the form crisp over the moving video. */}
                <form
                    onSubmit={submit}
                    className="rounded-3xl border border-line bg-bg/60 p-6 shadow-xl shadow-black/10 backdrop-blur-xl"
                >
                    <h1 className="mb-5 text-3xl font-bold tracking-tight text-fg">
                        {mode === 'register' ? 'Create your account' : 'Welcome back'}
                    </h1>

                    {mode === 'login' && (
                        <div className="mb-5 grid grid-cols-2 gap-1 rounded-full bg-surface-2 p-1">
                            <button
                                type="button"
                                aria-pressed={loginTab === 'pin'}
                                onClick={() => switchLoginTab('pin')}
                                className={`rounded-full py-2 text-xs font-semibold transition ${
                                    loginTab === 'pin' ? 'bg-accent text-accent-fg shadow-xs' : 'text-muted hover:text-fg'
                                }`}
                            >
                                4-digit PIN
                            </button>
                            <button
                                type="button"
                                aria-pressed={loginTab === 'password'}
                                onClick={() => switchLoginTab('password')}
                                className={`rounded-full py-2 text-xs font-semibold transition ${
                                    loginTab === 'password' ? 'bg-accent text-accent-fg shadow-xs' : 'text-muted hover:text-fg'
                                }`}
                            >
                                Email &amp; Password
                            </button>
                        </div>
                    )}

                    {mode === 'register' && (
                        <>
                            <Field label="Your name" value={form.name} onChange={set('name')} autoComplete="name" required error={error?.errors?.name?.[0]} />
                            <Field
                                label="Email"
                                type="email"
                                value={form.email}
                                onChange={set('email')}
                                autoComplete="email"
                                required
                                error={error?.errors?.email?.[0]}
                            />
                            <Field
                                label="Password (min 8 characters)"
                                type="password"
                                value={form.password}
                                onChange={set('password')}
                                autoComplete="new-password"
                                required
                                error={error?.errors?.password?.[0]}
                            />
                            <PinInput
                                label="4-digit quick login PIN"
                                value={form.pin}
                                onChange={(pin) => setForm((f) => ({ ...f, pin }))}
                                masked={false}
                                error={error?.errors?.pin?.[0]}
                            />
                        </>
                    )}

                    {mode === 'login' && loginTab === 'pin' && (
                        <>
                            <PinInput
                                label="Enter your 4-digit PIN"
                                value={form.pin}
                                onChange={(pin) => setForm((f) => ({ ...f, pin }))}
                                onComplete={submitPin}
                                disabled={busy}
                                masked
                                autoFocus
                                error={error?.errors?.pin?.[0]}
                            />

                            <p className="mb-2 text-center text-xs text-muted">
                                {busy ? 'Signing you in…' : 'Signs in automatically once all 4 digits are entered.'}
                            </p>
                        </>
                    )}

                    {mode === 'login' && loginTab === 'password' && (
                        <>
                            <Field
                                label="Email"
                                type="email"
                                value={form.email}
                                onChange={set('email')}
                                autoComplete="email"
                                required
                                error={error?.errors?.email?.[0]}
                            />
                            <Field
                                label="Password"
                                type="password"
                                value={form.password}
                                onChange={set('password')}
                                autoComplete="current-password"
                                required
                                error={error?.errors?.password?.[0]}
                            />
                        </>
                    )}

                    {error && Object.keys(error.errors || {}).length === 0 && <Notice tone="error">{error.message}</Notice>}

                    {(mode === 'register' || loginTab === 'password') && (
                        <Button type="submit" busy={busy} className="w-full">
                            {mode === 'register' ? 'Create account' : 'Sign in'}
                        </Button>
                    )}
                </form>
            </Screen>
        </>
    );
}
