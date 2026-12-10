import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, ApiError } from '../api';
import AdminNav from '../AdminNav';
import { timeAgo } from '../dates';
import { Button, Field, Notice, Screen } from '../ui';

const FILTERS = [
    ['all', 'All'],
    ['active', 'Active'],
    ['suspended', 'Suspended'],
    ['pending', 'Waiting'],
    ['approved', 'Approved'],
    ['rejected', 'Rejected'],
    ['none', 'No order yet'],
];

const ACCESS_TEXT = { approved: 'Approved', pending: 'Waiting for approval', rejected: 'Rejected', none: 'No order yet' };

export default function CustomersPage() {
    const [search, setSearch] = useState('');
    const [q, setQ] = useState('');
    const [status, setStatus] = useState('all');
    const [rows, setRows] = useState(null);
    const [hasMore, setHasMore] = useState(false);
    const [page, setPage] = useState(1);
    const [error, setError] = useState(null);

    // Wait until the typing stops before searching.
    useEffect(() => {
        const t = setTimeout(() => setQ(search.trim()), 300);

        return () => clearTimeout(t);
    }, [search]);

    useEffect(() => {
        let cancelled = false;
        setRows(null);
        setPage(1);
        setError(null);

        api(`/admin/customers?search=${encodeURIComponent(q)}&status=${status}`)
            .then((r) => {
                if (cancelled) return;
                setRows(r.customers);
                setHasMore(r.has_more);
            })
            .catch((e) => !cancelled && setError(e instanceof ApiError ? e.message : 'Could not load customers.'));

        return () => {
            cancelled = true;
        };
    }, [q, status]);

    async function more() {
        try {
            const r = await api(`/admin/customers?search=${encodeURIComponent(q)}&status=${status}&page=${page + 1}`);
            setRows((list) => [...list, ...r.customers]);
            setHasMore(r.has_more);
            setPage(page + 1);
        } catch (e) {
            setError(e.message || 'Could not load more.');
        }
    }

    return (
        <Screen title="Customers" footer={<Link to="/" className="underline">← Main menu</Link>}>
            <AdminNav />

            <Field label="Search" placeholder="Name, email or Etsy order number" value={search} onChange={(e) => setSearch(e.target.value)} />

            <div className="-mt-2 mb-4 flex flex-wrap gap-2">
                {FILTERS.map(([key, label]) => (
                    <button
                        key={key}
                        onClick={() => setStatus(key)}
                        className={`rounded-full border px-3 py-1 text-sm ${status === key ? 'border-fg bg-accent text-accent-fg' : 'border-line text-muted hover:text-fg'}`}
                    >
                        {label}
                    </button>
                ))}
            </div>

            {error && <Notice tone="error">{error}</Notice>}
            {!rows && !error && <p className="text-muted">Loading…</p>}
            {rows?.length === 0 && <p className="text-muted">No customers found.</p>}

            <ul className="space-y-2">
                {rows?.map((c) => (
                    <li key={c.id}>
                        <Link to={`/admin/customers/${c.id}`} className="block rounded-3xl bg-surface p-5 shadow-sm shadow-black/5 hover:shadow-md">
                            <div className="flex items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <div className="truncate font-semibold text-fg">{c.name}</div>
                                    <div className="truncate text-sm text-muted">{c.email}</div>
                                </div>
                                {!c.is_active && <span className="shrink-0 rounded-full border border-danger/60 px-2.5 py-0.5 text-xs font-medium text-danger">Suspended</span>}
                            </div>
                            <div className="mt-2 text-xs text-muted">
                                {ACCESS_TEXT[c.access_status]} · {c.scan_credits} credit{c.scan_credits === 1 ? '' : 's'} · {c.scans_total} scan{c.scans_total === 1 ? '' : 's'} · last seen {timeAgo(c.last_login_at)}
                            </div>
                        </Link>
                    </li>
                ))}
            </ul>

            {hasMore && (
                <Button variant="secondary" onClick={more} className="mt-3 w-full">
                    Load more
                </Button>
            )}
        </Screen>
    );
}
