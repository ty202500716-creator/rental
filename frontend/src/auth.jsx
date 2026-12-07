import { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { api } from './api';

const Ctx = createContext(null);
export const useAuth = () => useContext(Ctx);

export function AuthProvider({ children }) {
  const [state, setState] = useState({ user: null, profile: null, loading: true });
  const refresh = useCallback(async () => {
    try { const r = await api.get('auth/me'); setState({ user: r.user, profile: r.profile || null, loading: false }); return r.user; }
    catch { setState({ user: null, profile: null, loading: false }); return null; }
  }, []);
  useEffect(() => { refresh(); }, [refresh]);
  useEffect(() => { const f = () => setState((s) => ({ ...s, user: null, profile: null })); window.addEventListener('ars:unauthenticated', f); return () => window.removeEventListener('ars:unauthenticated', f); }, []);
  const login = async (identifier, password) => { await api.post('auth/login', { identifier, password }); return refresh(); };
  const logout = async () => { try { await api.post('auth/logout'); } catch { /* ignore */ } setState({ user: null, profile: null, loading: false }); };
  return <Ctx.Provider value={{ ...state, refresh, login, logout }}>{children}</Ctx.Provider>;
}
