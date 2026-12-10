import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { api, ApiError } from './api';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
    const [user, setUser] = useState(null);
    const [loading, setLoading] = useState(true);

    const refresh = useCallback(async () => {
        try {
            const { user } = await api('/me');
            setUser(user);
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
            login: async (email, password) => setUser((await api('/login', { method: 'POST', body: { email, password } })).user),
            register: async (name, email, password) =>
                setUser((await api('/register', { method: 'POST', body: { name, email, password } })).user),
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
