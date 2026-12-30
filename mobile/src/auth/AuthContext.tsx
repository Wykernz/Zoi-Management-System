import React, { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { apiClient } from '@/api/client';
import { localDb } from '@/db';
import { authStorage } from './storage';
import type { AuthUser } from '@/types/models';

const LOCAL_USER: AuthUser = {
  id: 'local-owner',
  name: 'Zoi Owner',
  email: 'local@patisseriedezoi.app',
};

interface AuthContextValue {
  token: string | null;
  user: AuthUser;
  isCloudConnected: boolean;
  isLoading: boolean;
  login: (email: string, password: string) => Promise<void>;
  disconnectCloud: () => Promise<void>;
  clearLocalWorkspace: () => Promise<void>;
  /** Alias for disconnectCloud so callers never accidentally wipe local data */
  logout: () => Promise<void>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [token, setToken] = useState<string | null>(null);
  const [user, setUser] = useState<AuthUser>(LOCAL_USER);
  const [isLoading, setIsLoading] = useState(true);

  useEffect(() => {
    (async () => {
      try {
        await localDb.init();
        const stored = await authStorage.load();
        setToken(stored.token);
        setUser(stored.user ?? LOCAL_USER);
      } catch {
        setToken(null);
        setUser(LOCAL_USER);
      } finally {
        setIsLoading(false);
      }
    })();
  }, []);

  const login = useCallback(async (email: string, password: string) => {
    const res = await apiClient.login(email.trim().toLowerCase(), password);
    await localDb.init();
    await authStorage.save(res.token, res.user);
    setToken(res.token);
    setUser(res.user);
  }, []);

  const disconnectCloud = useCallback(async () => {
    const activeToken = token;
    if (activeToken) {
      try {
        await apiClient.logout(activeToken);
      } catch {
        // Offline disconnect still succeeds locally without losing data
      }
    }
    await authStorage.clear();
    setToken(null);
    setUser(LOCAL_USER);
  }, [token]);

  const clearLocalWorkspace = useCallback(async () => {
    await authStorage.clear();
    await localDb.clearAllData();
    setToken(null);
    setUser(LOCAL_USER);
  }, []);

  const value = useMemo<AuthContextValue>(
    () => ({
      token,
      user,
      isCloudConnected: Boolean(token),
      isLoading,
      login,
      disconnectCloud,
      clearLocalWorkspace,
      logout: disconnectCloud,
    }),
    [token, user, isLoading, login, disconnectCloud, clearLocalWorkspace],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used within AuthProvider');
  return ctx;
}
