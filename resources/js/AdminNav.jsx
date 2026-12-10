import { NavLink } from 'react-router-dom';

const ITEMS = [
    ['/admin', 'Requests', true],
    ['/admin/customers', 'Customers', false],
    ['/admin/settings', 'Settings', false],
];

/** The three admin areas, shown at the top of every admin page. */
export default function AdminNav() {
    return (
        <nav aria-label="Admin sections" className="mb-5 flex gap-2 overflow-x-auto">
            {ITEMS.map(([to, label, end]) => (
                <NavLink
                    key={to}
                    to={to}
                    end={end}
                    className={({ isActive }) =>
                        `rounded-full border px-4 py-1.5 text-sm font-semibold whitespace-nowrap transition ${
                            isActive ? 'border-fg bg-accent text-accent-fg' : 'border-line bg-surface text-fg hover:border-faint'
                        }`
                    }
                >
                    {label}
                </NavLink>
            ))}
        </nav>
    );
}
