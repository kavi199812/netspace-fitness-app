import { useAuth } from '../auth';
import { Button, Notice, Screen } from '../ui';

/** Shown instead of the whole app when the shop owner has suspended this account. */
export default function SuspendedPage() {
    const { user, logout } = useAuth();

    return (
        <Screen title="Account suspended" footer={<span>Signed in as {user.email}</span>}>
            <Notice tone="warn">Your account has been suspended, so the app is switched off for now.</Notice>
            <p className="mb-6 text-muted">If you think this is a mistake, please send us a message on Etsy and we will sort it out.</p>
            <Button variant="secondary" onClick={logout} className="w-full">
                Sign out
            </Button>
        </Screen>
    );
}
