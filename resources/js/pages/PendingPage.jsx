import { useState } from 'react';
import { useAuth } from '../auth';
import { Button, Notice, Screen } from '../ui';
import OrderIdPage from './OrderIdPage';

export default function PendingPage() {
    const { user, refresh, logout } = useAuth();
    const [editing, setEditing] = useState(false);
    const [checking, setChecking] = useState(false);

    if (editing) return <OrderIdPage onDone={() => setEditing(false)} />;

    async function check() {
        setChecking(true);
        await refresh();
        setChecking(false);
    }

    return (
        <Screen
            title="Almost there"
            footer={
                <button className="underline" onClick={logout}>
                    Sign out ({user.email})
                </button>
            }
        >
            <Notice tone="info">
                Your order number was received. We&apos;re verifying it now. This usually takes up to 24 hours, and we&apos;ll email you as soon as it&apos;s approved.
            </Notice>

            <div className="flex flex-col gap-3">
                <Button onClick={check} busy={checking}>
                    Check status
                </Button>
                <Button variant="secondary" onClick={() => setEditing(true)}>
                    Wrong order number? Edit it
                </Button>
            </div>
        </Screen>
    );
}
