import { useEffect } from 'react';
import { NavLink, useLocation } from 'react-router-dom';
import { Icon } from './icons';

// `match` = the paths that keep a tab lit (a workout page still belongs to "Workouts").
const TABS = [
    // Home also stays lit on the modules that have no tab of their own (Body, Supplement guide, Profile).
    { key: 'home', label: 'Home', to: '/', match: ['/body', '/supplements', '/profile'], exact: true },
    { key: 'food', label: 'Food', to: '/food', match: ['/food', '/add', '/goals', '/scan'] },
    { key: 'assistant', label: 'Assistant', to: '/assistant', match: ['/assistant'] },
    { key: 'workouts', label: 'Workouts', to: '/workouts', match: ['/workouts', '/exercises', '/machines'] },
    { key: 'plan', label: 'Plan', to: '/plan', match: ['/plan'] },
];

const isActive = (tab, pathname) =>
    (tab.exact && pathname === '/') || tab.match.some((p) => pathname === p || pathname.startsWith(`${p}/`));

/** Shared bottom spacing so page content is never hidden behind the floating bar + orb. */
const HEIGHT = 'calc(5.75rem + env(safe-area-inset-bottom))';

/**
 * Curved-notch floating bottom navigation bar.
 * Adapts to Light & Dark themes using the app's design tokens (--surface, --brand, --fg, --muted).
 */
export default function BottomNav() {
    const { pathname } = useLocation();

    useEffect(() => {
        document.documentElement.style.setProperty('--tabbar', HEIGHT);

        return () => document.documentElement.style.removeProperty('--tabbar');
    }, []);

    const activeIdx = Math.max(0, TABS.findIndex((t) => isActive(t, pathname)));
    const activeTab = TABS[activeIdx];
    const notchCenter = (activeIdx + 0.5) * 100; // in 0..500 SVG viewBox coordinates
    const orbLeftPct = (activeIdx + 0.5) * 20;

    return (
        <nav
            aria-label="Main"
            className="pointer-events-none fixed inset-x-0 bottom-0 z-40 pb-[env(safe-area-inset-bottom)]"
        >
            <div className="mx-auto max-w-md px-4 pb-3 pt-6">
                <div className="pointer-events-auto relative h-[68px]">
                    {/* Bar background with smooth concave notch mask */}
                    <svg
                        viewBox="0 0 500 68"
                        preserveAspectRatio="none"
                        aria-hidden="true"
                        className="absolute inset-0 h-full w-full drop-shadow-[0_10px_24px_rgba(0,0,0,0.16)] dark:drop-shadow-[0_12px_28px_rgba(0,0,0,0.55)]"
                    >
                        <defs>
                            <mask id="bottom-nav-notch">
                                <rect x="0" y="0" width="500" height="68" rx="22" ry="22" fill="white" />
                                <g
                                    style={{
                                        transform: `translateX(${notchCenter}px)`,
                                        transition: 'transform 300ms cubic-bezier(0.34, 1.35, 0.64, 1)',
                                    }}
                                >
                                    <path d="M -54 -2 C -34 -2, -31 35, 0 35 C 31 35, 34 -2, 54 -2 Z" fill="black" />
                                </g>
                            </mask>
                        </defs>
                        <rect
                            x="0"
                            y="0"
                            width="500"
                            height="68"
                            rx="22"
                            ry="22"
                            fill="var(--surface)"
                            mask="url(#bottom-nav-notch)"
                        />
                    </svg>

                    {/* Floating circular orb for the active tab icon */}
                    <div
                        aria-hidden="true"
                        style={{
                            left: `${orbLeftPct}%`,
                            transition: 'left 300ms cubic-bezier(0.34, 1.35, 0.64, 1)',
                        }}
                        className="pointer-events-none absolute -top-[24px] flex size-[52px] -translate-x-1/2 items-center justify-center rounded-full bg-surface shadow-lg shadow-black/15 ring-1 ring-line/60 dark:shadow-black/50 dark:ring-white/10"
                    >
                        <span className="flex size-10 items-center justify-center rounded-full bg-brand/15 text-brand">
                            <Icon name={activeTab.key} size={22} />
                        </span>
                    </div>

                    {/* Interactive tab links */}
                    <ul className="relative z-10 grid h-full grid-cols-5 items-end pb-2">
                        {TABS.map((tab, idx) => {
                            const active = idx === activeIdx;

                            return (
                                <li key={tab.key} className="h-full">
                                    <NavLink
                                        to={tab.to}
                                        aria-current={active ? 'page' : undefined}
                                        className="flex h-full flex-col items-center justify-end gap-1 pb-0.5 text-[11px] transition"
                                    >
                                        <span
                                            className={`transition-all duration-200 ${
                                                active ? 'pointer-events-none -translate-y-2 scale-75 opacity-0' : 'text-muted hover:text-fg'
                                            }`}
                                        >
                                            <Icon name={tab.key} size={21} />
                                        </span>
                                        <span
                                            className={`leading-none transition-colors ${
                                                active ? 'font-bold text-fg' : 'font-medium text-muted'
                                            }`}
                                        >
                                            {tab.label}
                                        </span>
                                    </NavLink>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            </div>
        </nav>
    );
}
