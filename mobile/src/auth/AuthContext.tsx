import React, { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { apiClient } from '@/api/client';
import { localDb } from '@/db';
import { authStorage } from './storage';
import type { AuthUser } from '@/types/models';

interface AuthContextValue {
  token: string | null;
  user: AuthUser | null;
  isLoading: boolean;
  login: (email: string, password: string) => Promise<void>;
  logout: () => Promise<void>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [token, setToken] = useState<string | null>(null);
  const [user, setUser] = useState<AuthUser | null>(null);
  const [isLoading, setIsLoading] = useState(true);

  useEffect(() => {
    (async () => {
      await localDb.init();
      const stored = await authStorage.load();
      setToken(stored.token);
      setUser(stored.user);
      setIsLoading(false);
    })();
  }, []);

  const login = useCallback(async (email: string, password: string) => {
    const res = await apiClient.login(email.trim().toLowerCase(), password);
    await localDb.init();
    await authStorage.save(res.token, res.user);
    setToken(res.token);
    setUser(res.user);
  }, []);

  const logout = useCallback(async () => {
    const activeToken = token;
    if (activeToken) {
      try {
        await apiClient.logout(activeToken);
      } catch {
        // Offline logout still clears local credentials & data cleanly
      }
    }
    await authStorage.clear();
    await localDb.clearAllData();
    setToken(null);
    setUser(null);
  }, [token]);

  return (
    <AuthContext.Provider value={{ token, user, isLoading, login, logout }}>
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used within AuthProvider');
  return ctx;
}
