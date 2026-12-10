import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, ApiError } from '../api';
import AdminNav from '../AdminNav';
import { Button, Notice, Screen } from '../ui';

const TABS = ['pending', 'approved', 'rejected'];

const TINT = { mint: 'bg-tint-mint', lilac: 'bg-tint-lilac', peach: 'bg-tint-peach' };

function Stat({ label, value, to, highlight, tint }) {
    const body = (
        <>
            <div className={`text-2xl font-bold ${highlight ? 'text-warn' : 'text-fg'}`}>{value}</div>
            <div className="text-xs text-muted">{label}</div>
        </>
    );
    const cls = `rounded-3xl p-4 ${TINT[tint]}`;

    return to ? (
        <Link to={to} className={`${cls} hover:opacity-90`}>
            {body}
        </Link>
    ) : (
        <div className={cls}>{body}</div>
    );
}

export default function AdminPage() {
    const [status, setStatus] = useState('pending');
    const [rows, setRows] = useState(null);
    const [stats, setStats] = useState(null);
    const [error, setError] = useState(null);
    const [busyId, setBusyId] = useState(null);

    const loadStats = useCallback(() => {
        api('/admin/stats').then(setStats).catch(() => {}); // the numbers are a nice extra, not essential
    }, []);

    const load = useCallback(async () => {
        try {
            setError(null);
            setRows((await api(`/admin/access-requests?status=${status}`)).requests);
        } catch (e) {
            setError(e instanceof ApiError ? e.message : 'Could not load requests.');
        }
    }, [status]);

    useEffect(() => {
        setRows(null);
        load();
    }, [load]);

    useEffect(() => {
        loadStats();
    }, [loadStats]);

    async function act(row, action) {
        let body;

        if (action === 'reject') {
            const note = window.prompt('Optional note for the customer (shown in the email):', '');
            if (note === null) return; // cancelled
            body = { note };
        } else if (!window.confirm(`Approve ${row.user.email} for order ${row.etsy_order_id}?`)) {
            return;
        }

        setBusyId(row.id);
        try {
            await api(`/admin/access-requests/${row.id}/${action}`, { method: 'POST', body });
            await load();
            loadStats();
        } catch (e) {
            setError(e instanceof ApiError ? e.message : 'Action failed.');
        } finally {
            setBusyId(null);
        }
    }

    return (
        <Screen title="Admin" footer={<Link to="/" className="underline">← Main menu</Link>}>
            <AdminNav />

            {stats && (
                <div className="mb-6 grid grid-cols-3 gap-2">
                    <Stat tint="lilac" label="Customers" value={stats.customers} to="/admin/customers" />
                    <Stat tint="mint" label="Active" value={stats.active} />
                    <Stat tint="peach" label="Suspended" value={stats.suspended} to={stats.suspended ? '/admin/customers' : undefined} highlight={stats.suspended > 0} />
                    <Stat tint="peach" label="Waiting for approval" value={stats.pending_requests} highlight={stats.pending_requests > 0} />
                    <Stat tint="lilac" label="Scans, last 30 days" value={stats.scans_30d} />
                    <Stat tint="mint" label="Credits held" value={stats.credits_outstanding.toLocaleString()} />
                </div>
            )}

            <h2 className="mb-3 text-lg font-semibold text-fg">Access requests</h2>

            <div className="mb-4 flex gap-2">
                {TABS.map((t) => (
                    <button
                        key={t}
                        onClick={() => setStatus(t)}
                        className={`rounded-full px-3 py-1 text-sm capitalize ${status === t ? 'bg-accent text-accent-fg' : 'bg-surface text-fg ring-1 ring-line'}`}
                    >
                        {t}
                    </button>
                ))}
            </div>

            {error && <Notice tone="error">{error}</Notice>}
            {rows === null && !error && <p className="text-muted">Loading…</p>}
            {rows?.length === 0 && <p className="text-muted">Nothing here.</p>}

            <ul className="space-y-3">
                {rows?.map((row) => (
                    <li key={row.id} className="rounded-3xl bg-surface p-5 shadow-sm shadow-black/5">
                        <div className="font-semibold text-fg">{row.user.name}</div>
                        <div className="text-sm text-muted">{row.user.email}</div>
                        <div className="mt-2 text-sm">
                            Etsy order: <span className="font-mono text-fg">{row.etsy_order_id ?? 'none (free access)'}</span>
                        </div>
                        <div className="text-xs text-faint">Submitted {new Date(row.submitted_at).toLocaleString()}</div>
                        {row.admin_note && <div className="mt-1 text-sm text-warn">Note: {row.admin_note}</div>}

                        {row.status === 'pending' && (
                            <div className="mt-3 flex gap-2">
                                <Button busy={busyId === row.id} onClick={() => act(row, 'approve')}>
                                    Approve
                                </Button>
                                <Button variant="danger" busy={busyId === row.id} onClick={() => act(row, 'reject')}>
                                    Reject
                                </Button>
                            </div>
                        )}
                    </li>
                ))}
            </ul>
        </Screen>
    );
}
