// Line icons shared by the main menu tiles and the bottom tab bar. They draw with `currentColor`,
// so they follow the theme; no colored emoji anywhere.

const BASE = { viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 1.8, strokeLinecap: 'round', strokeLinejoin: 'round', 'aria-hidden': true };

const PATHS = {
    home: (
        <>
            <path d="M3 11.5 12 4l9 7.5" />
            <path d="M5.5 10v9.5h13V10" />
            <path d="M10 19.5v-5h4v5" />
        </>
    ),
    food: (
        <>
            <path d="M7 3v8a2 2 0 0 0 2 2v8" />
            <path d="M5 3v6M9 3v6" />
            <path d="M17 3c-2 1.5-3 4-3 7v3h3v8" />
        </>
    ),
    scan: (
        <>
            <path d="M4 8V6a2 2 0 0 1 2-2h2M16 4h2a2 2 0 0 1 2 2v2M20 16v2a2 2 0 0 1-2 2h-2M8 20H6a2 2 0 0 1-2-2v-2" />
            <circle cx="12" cy="12" r="3.2" />
        </>
    ),
    workouts: <path d="M6.5 6.5v11M17.5 6.5v11M3.5 9v6M20.5 9v6M6.5 12h11" />,
    plan: (
        <>
            <rect x="3.5" y="5" width="17" height="15.5" rx="2" />
            <path d="M3.5 10h17M8 3v4M16 3v4" />
        </>
    ),
    goals: (
        <>
            <circle cx="12" cy="12" r="9" />
            <circle cx="12" cy="12" r="5" />
            <circle cx="12" cy="12" r="1.2" />
        </>
    ),
    requests: (
        <>
            <path d="M3.5 13.5 6 5.5h12l2.5 8" />
            <path d="M3.5 13.5V18a1.5 1.5 0 0 0 1.5 1.5h14a1.5 1.5 0 0 0 1.5-1.5v-4.5h-5.5a3 3 0 0 1-6 0Z" />
        </>
    ),
    customers: (
        <>
            <circle cx="9" cy="8" r="3.2" />
            <path d="M3 19.5c.6-3.3 3-5 6-5s5.4 1.7 6 5" />
            <path d="M16 5.2a3.2 3.2 0 0 1 0 5.6M18 14.8c1.7.6 2.7 2.1 3 4.7" />
        </>
    ),
    body: (
        <>
            <rect x="3.5" y="4" width="17" height="16" rx="4" />
            <path d="M8 9.5a4.5 4.5 0 0 1 8 0" />
            <path d="m12 9.5 1.8-2" />
        </>
    ),
    machine: (
        <>
            <path d="M5 3.5h14M7 3.5v17M17 3.5v17M5 20.5h14" />
            <rect x="9.5" y="7" width="5" height="3" rx="1" />
            <rect x="9.5" y="12" width="5" height="3" rx="1" />
        </>
    ),
    supplements: (
        <>
            <path d="m10.5 20.5 10-10a4.95 4.95 0 1 0-7-7l-10 10a4.95 4.95 0 1 0 7 7Z" />
            <path d="m8.5 8.5 7 7" />
        </>
    ),
    assistant: (
        <>
            <path d="M4 6.5A2.5 2.5 0 0 1 6.5 4h11A2.5 2.5 0 0 1 20 6.5v7a2.5 2.5 0 0 1-2.5 2.5H11l-4.5 4v-4h0A2.5 2.5 0 0 1 4 13.5Z" />
            <path d="M12 7.2v4.6M9.7 9.5h4.6" />
        </>
    ),
    send: (
        <>
            <path d="M12 19V6" />
            <path d="m6.5 11.5 5.5-5.5 5.5 5.5" />
        </>
    ),
    mic: (
        <>
            <rect x="9" y="3" width="6" height="11" rx="3" />
            <path d="M5.5 11.5a6.5 6.5 0 0 0 13 0M12 18v3" />
        </>
    ),
    'chevron-left': <path d="m14.5 6-6 6 6 6" />,
    'chevron-right': <path d="m9.5 6 6 6-6 6" />,
    settings: (
        <>
            <path d="M4 7h9M17 7h3M4 17h3M11 17h9" />
            <circle cx="15" cy="7" r="2" />
            <circle cx="9" cy="17" r="2" />
        </>
    ),
};

export function Icon({ name, size = 24, className }) {
    return (
        <svg {...BASE} width={size} height={size} className={className}>
            {PATHS[name]}
        </svg>
    );
}
