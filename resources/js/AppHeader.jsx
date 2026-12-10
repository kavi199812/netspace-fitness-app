import { Link, useLocation } from 'react-router-dom';
import { useAuth } from './auth';
import { useTheme } from './theme';

export const APP_NAME = 'Fitness'; // shown next to the logo; change it here

const ICON = { width: 18, height: 18, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 2, strokeLinecap: 'round', strokeLinejoin: 'round', 'aria-hidden': true };

const SunIcon = () => (
    <svg {...ICON}>
        <circle cx="12" cy="12" r="4" />
        <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41" />
    </svg>
);

const MoonIcon = () => (
    <svg {...ICON}>
        <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z" />
    </svg>
);

const GridIcon = () => (
    <svg {...ICON}>
        <rect x="3" y="3" width="7" height="7" rx="1" />
        <rect x="14" y="3" width="7" height="7" rx="1" />
        <rect x="14" y="14" width="7" height="7" rx="1" />
        <rect x="3" y="14" width="7" height="7" rx="1" />
    </svg>
);

const UserIcon = () => (
    <svg {...ICON}>
        <circle cx="12" cy="8.5" r="3.5" />
        <path d="M5.5 19.5c.8-3.4 3.4-5 6.5-5s5.7 1.6 6.5 5" />
    </svg>
);

// Buttons sit inside the capsule, so they use the page color to stand out from it.
const PILL = 'inline-flex items-center gap-2 rounded-full bg-surface-2 text-sm font-semibold text-fg transition hover:bg-line';

export default function AppHeader() {
    const { user } = useAuth();
    const { theme, toggle } = useTheme();
    const { pathname } = useLocation();
    // Customers get the bottom tab bar instead; the shop owner still needs a way back to the admin menu.
    const showMenu = user?.is_admin && pathname !== '/';
    const showProfile = user && !user.is_admin && user.is_active && user.access_status === 'approved' && !user.needs_onboarding;
    const onProfile = pathname === '/profile';
    const next = theme === 'dark' ? 'light' : 'dark';

    return (
        // Sticky, so the capsule stays at the top. A solid capsule plus a fade behind it keeps scrolling content from showing through.
        <header className="sticky top-0 z-30 pt-[calc(env(safe-area-inset-top)+0.75rem)] before:pointer-events-none before:absolute before:inset-x-0 before:-bottom-5 before:top-0 before:-z-10 before:bg-linear-to-b before:from-bg before:via-bg/90 before:to-transparent">
            <div className="mx-auto flex h-[4.5rem] max-w-md items-center px-4">
                {/* One soft capsule holds the logo and the buttons. */}
                <div className="flex w-full items-center justify-between rounded-full bg-surface py-1.5 pl-1.5 pr-1.5 shadow-sm shadow-black/5">
                    <Link to="/" className="flex items-center gap-3 rounded-full py-1 pl-3 pr-3 font-semibold text-fg">
                        {/* Two versions of the logo; CSS shows the one that suits the current theme (no flash, no JS). */}
                        <img src="/brand/logo-on-light.png" alt="" width="368" height="320" className="h-7 w-auto dark:hidden" />
                        <img src="/brand/logo-on-dark.png" alt="" width="368" height="320" className="hidden h-7 w-auto dark:block" />
                        {APP_NAME}
                    </Link>

                    <div className="flex items-center gap-2">
                        {showMenu && (
                            <Link to="/" className={`${PILL} h-10 px-4`}>
                                <GridIcon />
                                Menu
                            </Link>
                        )}
                        {showProfile && (
                            <Link
                                to="/profile"
                                aria-label="My profile"
                                title="My profile"
                                className={`relative inline-flex size-10 items-center justify-center rounded-full transition ${
                                    user.avatar_url
                                        ? onProfile
                                            ? 'ring-2 ring-brand ring-offset-2 ring-offset-surface'
                                            : 'ring-1 ring-line hover:ring-brand'
                                        : onProfile
                                            ? 'bg-accent text-accent-fg'
                                            : 'bg-surface-2 text-fg hover:bg-line'
                                }`}
                            >
                                {user.avatar_url ? (
                                    <img src={user.avatar_url} alt={user.name} className="size-full rounded-full object-cover" />
                                ) : (
                                    <UserIcon />
                                )}
                                {user.checkin_due && (
                                    <span
                                        aria-label="Weekly check-in due"
                                        className="absolute right-0 top-0 size-2.5 rounded-full bg-brand ring-2 ring-surface"
                                    />
                                )}
                            </Link>
                        )}
                        <button onClick={toggle} aria-label={`Switch to ${next} theme`} title={`Switch to ${next} theme`} className={`${PILL} size-10 justify-center`}>
                            {theme === 'dark' ? <SunIcon /> : <MoonIcon />}
                        </button>
                    </div>
                </div>
            </div>
        </header>
    );
}
