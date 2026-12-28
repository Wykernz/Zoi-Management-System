import React, { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { AppState, Platform } from 'react-native';
import NetInfo from '@react-native-community/netinfo';
import { useAuth } from '@/auth/AuthContext';
import { syncManager, type SyncSnapshot } from './SyncManager';

interface SyncContextValue extends SyncSnapshot {
  triggerSync: () => Promise<void>;
  notifyLocalChange: () => void;
}

const SyncContext = createContext<SyncContextValue | null>(null);

export function SyncProvider({ children }: { children: React.ReactNode }) {
  const { token } = useAuth();
  const [snapshot, setSnapshot] = useState<SyncSnapshot>({
    status: 'idle',
    pendingCount: 0,
    lastSyncedAt: null,
    lastError: null,
    dataVersion: 0,
  });

  useEffect(() => syncManager.subscribe(setSnapshot), []);

  const triggerSync = useCallback(async () => {
    await syncManager.syncNow(token);
  }, [token]);

  const notifyLocalChange = useCallback(() => {
    syncManager.notifyLocalChange();
    if (token) {
      syncManager.syncNow(token).catch(() => {});
    }
  }, [token]);

  // Initial sync on app startup / sign-in
  useEffect(() => {
    syncManager.refreshPendingCount().catch(() => {});
    if (token) {
      syncManager.syncNow(token).catch(() => {});
    }
  }, [token]);

  // Platform-aware automatic reconnect & foreground resume triggers
  useEffect(() => {
    if (!token) return;

    if (Platform.OS === 'web' && typeof window !== 'undefined') {
      const handleOnline = () => syncManager.syncNow(token);
      const handleVisibility = () => {
        if (document.visibilityState === 'visible') {
          syncManager.syncNow(token);
        }
      };

      window.addEventListener('online', handleOnline);
      document.addEventListener('visibilitychange', handleVisibility);

      return () => {
        window.removeEventListener('online', handleOnline);
        document.removeEventListener('visibilitychange', handleVisibility);
      };
    }

    const netUnsub = NetInfo.addEventListener((state) => {
      if (state.isConnected && state.isInternetReachable !== false) {
        syncManager.syncNow(token);
      }
    });

    const appSub = AppState.addEventListener('change', (nextState) => {
      if (nextState === 'active') {
        syncManager.syncNow(token);
      }
    });

    return () => {
      netUnsub();
      appSub.remove();
    };
  }, [token]);

  return (
    <SyncContext.Provider value={{ ...snapshot, triggerSync, notifyLocalChange }}>
      {children}
    </SyncContext.Provider>
  );
}

export function useSync(): SyncContextValue {
  const ctx = useContext(SyncContext);
  if (!ctx) throw new Error('useSync must be used within SyncProvider');
  return ctx;
}
