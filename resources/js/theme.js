import { useCallback, useEffect, useState } from 'react';

const KEY = 'theme'; // 'light' | 'dark'. Absent = follow the phone/computer setting.

function stored() {
    try {
        const v = localStorage.getItem(KEY);

        return v === 'light' || v === 'dark' ? v : null;
    } catch {
        return null; // private mode / storage blocked: just don't remember the choice
    }
}

export function applyTheme(theme) {
    const root = document.documentElement;
    root.classList.toggle('dark', theme === 'dark');
    root.style.colorScheme = theme;
    // Colors the phone's browser bar / status bar to match.
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', theme === 'dark' ? '#0a0a0a' : '#ffffff');
}

export function useTheme() {
    const [theme, setTheme] = useState(() => (document.documentElement.classList.contains('dark') ? 'dark' : 'light'));

    useEffect(() => {
        applyTheme(theme);
    }, [theme]);

    // Until the customer picks a theme themselves, follow the device setting live.
    useEffect(() => {
        const mq = window.matchMedia('(prefers-color-scheme: dark)');
        const onChange = () => {
            if (!stored()) setTheme(mq.matches ? 'dark' : 'light');
        };
        mq.addEventListener('change', onChange);

        return () => mq.removeEventListener('change', onChange);
    }, []);

    const toggle = useCallback(() => {
        const next = theme === 'dark' ? 'light' : 'dark';
        try {
            localStorage.setItem(KEY, next);
        } catch {
            // ignore
        }
        setTheme(next);
    }, [theme]);

    return { theme, toggle };
}
