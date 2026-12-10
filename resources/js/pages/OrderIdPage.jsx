import { useState } from 'react';
import { api, ApiError } from '../api';
import { useAuth } from '../auth';
import { Button, Field, Notice, Screen } from '../ui';

/** Customer enters their Etsy order number; shown first, and again after a rejection or an edit. */
export default function OrderIdPage({ onDone }) {
    const { user, setUser, logout } = useAuth();
    const [orderId, setOrderId] = useState('');
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(false);

    async function submit(e) {
        e.preventDefault();
        setBusy(true);
        setError(null);

        try {
            const { user } = await api('/access-request', { method: 'POST', body: { etsy_order_id: orderId } });
            setUser(user);
            onDone?.();
        } catch (err) {
            setError(err instanceof ApiError ? err : new ApiError('Something went wrong.', 0));
        } finally {
            setBusy(false);
        }
    }

    return (
        <Screen
            title="Unlock your app"
            footer={
                <button className="underline" onClick={logout}>
                    Sign out ({user.email})
                </button>
            }
        >
            {user.access_status === 'rejected' && (
                <Notice tone="warn">
                    We couldn&apos;t verify your previous order number.
                    {user.access_note ? ` Note: ${user.access_note}` : ''} Please check it and try again.
                </Notice>
            )}

            <p className="mb-5 text-muted">
                Enter the <strong>order number</strong> from your Etsy purchase. We&apos;ll verify it and unlock your account, usually within 24 hours.
            </p>

            <form onSubmit={submit}>
                <Field
                    label="Etsy order number"
                    inputMode="numeric"
                    placeholder="e.g. 3456789012"
                    value={orderId}
                    onChange={(e) => setOrderId(e.target.value)}
                    required
                    error={error?.errors.etsy_order_id?.[0]}
                />
                {error && !error.errors.etsy_order_id && <Notice tone="error">{error.message}</Notice>}
                <Button type="submit" busy={busy} className="w-full">
                    Submit for approval
                </Button>
            </form>

            <p className="mt-6 text-sm text-muted">
                Where to find it: Etsy → You → Purchases and reviews → open your order. The order number is shown in the order details.
            </p>
        </Screen>
    );
}
