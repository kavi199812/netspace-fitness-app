import { useEffect } from 'react';
import { NavLink, useLocation } from 'react-router-dom';
import { Icon } from './icons';

// `match` = the paths that keep a tab lit (a workout page still belongs to "Workouts").
const TABS = [
    // Home also stays lit on the modules that have no tab of their own (Body).
    { key: 'home', label: 'Home', to: '/', match: ['/body'], exact: true },
    { key: 'food', label: 'Food', to: '/food', match: ['/food', '/add', '/goals', '/scan'] },
    { key: 'assistant', label: 'Assistant', to: '/assistant', match: ['/assistant'] },
    { key: 'workouts', label: 'Workouts', to: '/workouts', match: ['/workouts', '/exercises', '/machines'] },
    { key: 'plan', label: 'Plan', to: '/plan', match: ['/plan'] },
];

const isActive = (tab, pathname) =>
    (tab.exact && pathname === '/') || tab.match.some((p) => pathname === p || pathname.startsWith(`${p}/`));

/** The tab height, shared with the pages (via a CSS variable) so their last line is never hidden behind it. */
const HEIGHT = 'calc(4.25rem + env(safe-area-inset-bottom))';

/**
 * Bottom tab bar for approved customers: the places they use every day, one tap away.
 * Rendered by App.jsx only for customers (the shop owner has no fitness pages).
 */
export default function BottomNav() {
    const { pathname } = useLocation();

    useEffect(() => {
        document.documentElement.style.setProperty('--tabbar', HEIGHT);

        return () => document.documentElement.style.removeProperty('--tabbar');
    }, []);

    return (
        <nav
            aria-label="Main"
            className="fixed inset-x-0 bottom-0 z-40 pb-[env(safe-area-inset-bottom)]"
        >
            <div className="mx-auto max-w-md px-4 pb-3">
                <ul className="flex items-stretch justify-between rounded-full bg-nav p-1.5 shadow-xl shadow-black/25">
                    {TABS.map((tab) => {
                        const active = isActive(tab, pathname);

                        return (
                            <li key={tab.key} className="flex-1">
                                <NavLink
                                    to={tab.to}
                                    aria-current={active ? 'page' : undefined}
                                    className={`flex flex-col items-center gap-0.5 rounded-full py-1.5 text-[11px] font-semibold transition ${
                                        active ? 'bg-white text-neutral-900' : 'text-nav-fg hover:text-white'
                                    }`}
                                >
                                    <Icon name={tab.key} />
                                    {tab.label}
                                </NavLink>
                            </li>
                        );
                    })}
                </ul>
            </div>
        </nav>
    );
}
