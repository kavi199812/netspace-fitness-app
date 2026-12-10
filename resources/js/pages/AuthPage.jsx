import { useState } from 'react';
import { ApiError } from '../api';
import { useAuth } from '../auth';
import { Button, Field, Notice, Screen } from '../ui';
import VideoBackground from '../VideoBackground';

export default function AuthPage() {
    const { login, register } = useAuth();
    const [mode, setMode] = useState('register');
    const [form, setForm] = useState({ name: '', email: '', password: '' });
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(false);

    const set = (key) => (e) => setForm({ ...form, [key]: e.target.value });

    async function submit(e) {
        e.preventDefault();
        setBusy(true);
        setError(null);

        try {
            if (mode === 'register') await register(form.name, form.email, form.password);
            else await login(form.email, form.password);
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
                        <button className="text-fg underline" onClick={() => setMode('login')}>
                            Sign in
                        </button>
                    </>
                ) : (
                    <>
                        New here?{' '}
                        <button className="text-fg underline" onClick={() => setMode('register')}>
                            Create an account
                        </button>
                    </>
                )
            }
        >
            {/* A frosted card keeps the form crisp over the moving video. */}
            <form
                onSubmit={submit}
                className="rounded-3xl border border-line bg-bg/55 p-6 shadow-xl shadow-black/10 backdrop-blur-xl"
            >
                <h1 className="mb-6 text-3xl font-bold tracking-tight text-fg">
                    {mode === 'register' ? 'Create your account' : 'Welcome back'}
                </h1>
                {mode === 'register' && (
                    <Field label="Your name" value={form.name} onChange={set('name')} autoComplete="name" required error={error?.errors.name?.[0]} />
                )}
                <Field
                    label="Email"
                    type="email"
                    value={form.email}
                    onChange={set('email')}
                    autoComplete="email"
                    required
                    error={error?.errors.email?.[0]}
                />
                <Field
                    label="Password (min 8 characters)"
                    type="password"
                    value={form.password}
                    onChange={set('password')}
                    autoComplete={mode === 'register' ? 'new-password' : 'current-password'}
                    required
                    error={error?.errors.password?.[0]}
                />
                {error && Object.keys(error.errors).length === 0 && <Notice tone="error">{error.message}</Notice>}
                <Button type="submit" busy={busy} className="w-full">
                    {mode === 'register' ? 'Create account' : 'Sign in'}
                </Button>
            </form>
        </Screen>
        </>
    );
}
