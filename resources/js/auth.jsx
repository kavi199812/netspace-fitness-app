import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { api, ApiError } from './api';

const AuthContext = createContext(null);
const LAST_EMAIL_KEY = 'fitness_last_email';

export function getRememberedEmail() {
    try {
        return localStorage.getItem(LAST_EMAIL_KEY) || '';
    } catch {
        return '';
    }
}

export function rememberEmail(email) {
    try {
        if (email) localStorage.setItem(LAST_EMAIL_KEY, email.trim().toLowerCase());
        else localStorage.removeItem(LAST_EMAIL_KEY);
    } catch {
        // private browsing / disabled storage
    }
}

export function AuthProvider({ children }) {
    const [user, setUser] = useState(null);
    const [loading, setLoading] = useState(true);

    const refresh = useCallback(async () => {
        try {
            const { user } = await api('/me');
            setUser(user);
            if (user?.email) rememberEmail(user.email);
        } catch (e) {
            // 401 just means "not signed in"; anything else leaves the previous state alone.
            if (e instanceof ApiError && e.status === 401) setUser(null);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        refresh();
    }, [refresh]);

    // An API call came back "suspended": re-read the account so the app shows the suspended screen.
    useEffect(() => {
        window.addEventListener('account-suspended', refresh);

        return () => window.removeEventListener('account-suspended', refresh);
    }, [refresh]);

    const value = useMemo(
        () => ({
            user,
            loading,
            refresh,
            setUser,
            login: async (email, password) => {
                const { user } = await api('/login', { method: 'POST', body: { email, password } });
                if (user?.email) rememberEmail(user.email);
                setUser(user);
            },
            loginWithPin: async (pin, email = null) => {
                const body = email ? { pin, email } : { pin };
                const { user } = await api('/login/pin', { method: 'POST', body });
                if (user?.email) rememberEmail(user.email);
                setUser(user);
            },
            register: async (name, email, password, pin) => {
                const { user } = await api('/register', { method: 'POST', body: { name, email, password, pin } });
                if (user?.email) rememberEmail(user.email);
                setUser(user);
            },
            logout: async () => {
                await api('/logout', { method: 'POST' });
                setUser(null);
            },
        }),
        [user, loading, refresh],
    );

    return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export const useAuth = () => useContext(AuthContext);
