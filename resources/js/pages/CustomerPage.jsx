import { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { api, ApiError } from '../api';
import AdminNav from '../AdminNav';
import { timeAgo } from '../dates';
import { Button, Field, Notice, Screen, Select } from '../ui';

const REASON = {
    approval_grant: 'Order approved',
    scan: 'Plate scan',
    scan_refund: 'Scan refunded',
    admin_adjust: 'Changed by you',
};

const ACCESS_TEXT = { approved: 'Approved', pending: 'Waiting for approval', rejected: 'Rejected', none: 'No order submitted yet' };

const Card = ({ title, children }) => (
    <section className="mb-4 rounded-3xl bg-surface p-5 shadow-sm shadow-black/5">
        {title && <h2 className="mb-3 font-semibold text-fg">{title}</h2>}
        {children}
    </section>
);

export default function CustomerPage() {
    const { id } = useParams();
    const navigate = useNavigate();

    const [data, setData] = useState(null);
    const [error, setError] = useState(null);
    const [note, setNote] = useState(null); // { tone, text }
    const [adminNote, setAdminNote] = useState('');
    const [mode, setMode] = useState('add');
    const [amount, setAmount] = useState('');
    const [reason, setReason] = useState('');
    const [amountError, setAmountError] = useState(null);
    const [busy, setBusy] = useState(null); // 'status' | 'credits' | 'note' | 'delete'

    useEffect(() => {
        api(`/admin/customers/${id}`)
            .then((r) => {
                setData(r);
                setAdminNote(r.customer.admin_note ?? '');
            })
            .catch((e) => setError(e.status === 404 ? 'Customer not found.' : e.message || 'Could not load the customer.'));
    }, [id]);

    const footer = <Link to="/admin/customers" className="underline">← All customers</Link>;

    if (error && !data) return <Screen title="Customer" footer={footer}><AdminNav /><Notice tone="error">{error}</Notice></Screen>;
    if (!data) return <Screen title="Customer" footer={footer}><AdminNav /><p className="text-muted">Loading…</p></Screen>;

    const { customer: c, transactions } = data;
    const patchCustomer = (patch) => setData((d) => ({ ...d, customer: { ...d.customer, ...patch } }));

    async function run(key, fn) {
        setBusy(key);
        setNote(null);
        setError(null);

        try {
            await fn();
        } catch (e) {
            if (e instanceof ApiError && e.errors.amount) setAmountError(e.errors.amount[0]);
            else if (e instanceof ApiError && e.errors.confirm_email) setNote({ tone: 'error', text: e.errors.confirm_email[0] });
            else setNote({ tone: 'error', text: e.message || 'Something went wrong.' });
        } finally {
            setBusy(null);
        }
    }

    function toggleActive() {
        const suspending = c.is_active;

        if (suspending && !window.confirm(`Suspend ${c.name}? They are signed out at once and cannot use the app until you reactivate them.`)) return;

        run('status', async () => {
            const res = await api(`/admin/customers/${c.id}`, { method: 'PATCH', body: { is_active: !suspending } });
            patchCustomer({ is_active: res.customer.is_active });
            setNote({ tone: 'info', text: suspending ? 'Account suspended.' : 'Account reactivated.' });
        });
    }

    function applyCredits(e) {
        e.preventDefault();
        setAmountError(null);

        run('credits', async () => {
            const res = await api(`/admin/customers/${c.id}/credits`, { method: 'POST', body: { mode, amount: amount === '' ? null : Number(amount), note: reason.trim() || null } });
            patchCustomer({ scan_credits: res.scan_credits });

            if (res.changed) {
                setData((d) => ({ ...d, transactions: [res.transaction, ...d.transactions].slice(0, 20) }));
                setNote({ tone: 'info', text: `Done. Balance is now ${res.scan_credits}.` });
            } else {
                setNote({ tone: 'info', text: 'Nothing changed: the balance was already that.' });
            }
            setAmount('');
            setReason('');
        });
    }

    function saveNote() {
        if (adminNote.trim() === (c.admin_note ?? '')) return;

        run('note', async () => {
            const res = await api(`/admin/customers/${c.id}`, { method: 'PATCH', body: { admin_note: adminNote } });
            patchCustomer({ admin_note: res.customer.admin_note });
        });
    }

    function remove() {
        const typed = window.prompt(
            `This permanently deletes ${c.name} and everything they logged (meals, workouts, plans, scans). It cannot be undone.\n\nType their email to confirm:`,
            '',
        );
        if (typed === null) return;

        run('delete', async () => {
            await api(`/admin/customers/${c.id}`, { method: 'DELETE', body: { confirm_email: typed } });
            navigate('/admin/customers');
        });
    }

    const modeHelp = { add: 'Credits to add', remove: 'Credits to take away', set: 'New balance' };

    return (
        <Screen title={c.name} footer={footer}>
            <AdminNav />
            {error && <Notice tone="error">{error}</Notice>}
            {note && <Notice tone={note.tone}>{note.text}</Notice>}

            <Card>
                <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0">
                        <div className="truncate text-fg">{c.email}</div>
                        <div className="text-sm text-muted">Joined {new Date(c.created_at).toLocaleDateString()} · last seen {timeAgo(c.last_login_at)}</div>
                    </div>
                    <span className={`shrink-0 rounded-full border px-2.5 py-0.5 text-xs font-medium ${c.is_active ? 'border-line text-muted' : 'border-danger/60 text-danger'}`}>
                        {c.is_active ? 'Active' : 'Suspended'}
                    </span>
                </div>
                <Button variant={c.is_active ? 'danger' : 'primary'} onClick={toggleActive} busy={busy === 'status'} className="mt-4 w-full">
                    {c.is_active ? 'Suspend this account' : 'Reactivate this account'}
                </Button>
            </Card>

            <Card title="Etsy order">
                <div className="text-sm text-muted">
                    {ACCESS_TEXT[c.access.status]}
                    {c.access.etsy_order_id && (
                        <>
                            {' · order '}
                            <span className="font-mono text-fg">{c.access.etsy_order_id}</span>
                        </>
                    )}
                </div>
                {c.access.status === 'pending' && (
                    <Link to="/admin" className="mt-2 inline-block text-sm text-fg underline">
                        Approve or reject it under Requests
                    </Link>
                )}
            </Card>

            <Card title="AI scan credits">
                <div className="mb-4 text-4xl font-bold text-fg">{c.scan_credits}</div>

                <form onSubmit={applyCredits}>
                    <Select label="What do you want to do?" value={mode} onChange={(e) => setMode(e.target.value)}>
                        <option value="add">Add credits</option>
                        <option value="remove">Remove credits</option>
                        <option value="set">Set the balance to an exact number</option>
                    </Select>
                    <Field label={modeHelp[mode]} inputMode="numeric" value={amount} onChange={(e) => setAmount(e.target.value)} required error={amountError} />
                    <Field label="Reason (optional, only you see it)" value={reason} maxLength={200} onChange={(e) => setReason(e.target.value)} />
                    <Button type="submit" busy={busy === 'credits'} className="w-full">
                        Apply
                    </Button>
                </form>

                <h3 className="mb-2 mt-6 text-sm font-semibold text-fg">Recent changes</h3>
                {transactions.length === 0 && <p className="text-sm text-faint">No credit changes yet.</p>}
                <ul className="space-y-2">
                    {transactions.map((t) => (
                        <li key={t.id} className="flex items-start justify-between gap-3 text-sm">
                            <div className="min-w-0">
                                <div className="text-fg">{REASON[t.reason] ?? t.reason}</div>
                                <div className="truncate text-xs text-faint">
                                    {new Date(t.created_at).toLocaleString()}
                                    {t.note ? ` · ${t.note}` : ''}
                                </div>
                            </div>
                            <div className="shrink-0 text-right">
                                <div className={t.amount > 0 ? 'text-fg' : 'text-muted'}>{t.amount > 0 ? `+${t.amount}` : t.amount}</div>
                                <div className="text-xs text-faint">balance {t.balance_after}</div>
                            </div>
                        </li>
                    ))}
                </ul>
            </Card>

            <Card title="Usage">
                <div className="grid grid-cols-2 gap-3 text-sm">
                    {[
                        ['Plate scans', c.usage.scans],
                        ['Meals logged', c.usage.food_entries],
                        ['Workouts', c.usage.workouts],
                        ['Coach plans', c.usage.plans],
                    ].map(([label, value]) => (
                        <div key={label}>
                            <div className="text-xl font-bold text-fg">{value}</div>
                            <div className="text-muted">{label}</div>
                        </div>
                    ))}
                </div>
            </Card>

            <Card title="Private note">
                <textarea
                    rows={3}
                    maxLength={2000}
                    value={adminNote}
                    onChange={(e) => setAdminNote(e.target.value)}
                    onBlur={saveNote}
                    placeholder="Only you can see this. For example: paid by bank transfer."
                    className="w-full rounded-xl border border-line bg-bg px-3.5 py-2.5 text-fg outline-none placeholder:text-faint focus:border-fg"
                />
            </Card>

            <button className="mx-auto mt-2 block text-sm text-muted hover:text-danger" onClick={remove} disabled={busy === 'delete'}>
                Delete this customer permanently
            </button>
        </Screen>
    );
}
