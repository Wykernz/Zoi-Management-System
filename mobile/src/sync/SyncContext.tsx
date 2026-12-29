import React, { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { useAuth } from '@/auth/AuthContext';
import { syncManager, type SyncSnapshot } from './SyncManager';
import { subscribeReconnect } from './reconnect';

interface SyncContextValue extends SyncSnapshot {
  triggerSync: () => Promise<void>;
  retryFailed: () => Promise<void>;
  notifyLocalChange: () => void;
}

const SyncContext = createContext<SyncContextValue | null>(null);

export function SyncProvider({ children }: { children: React.ReactNode }) {
  const { token } = useAuth();
  const [snapshot, setSnapshot] = useState<SyncSnapshot>({
    status: 'idle',
    pendingCount: 0,
    failedCount: 0,
    lastSyncedAt: null,
    lastError: null,
    dataVersion: 0,
  });

  useEffect(() => syncManager.subscribe(setSnapshot), []);

  const triggerSync = useCallback(async () => {
    await syncManager.syncNow(token);
  }, [token]);

  const retryFailed = useCallback(async () => {
    await syncManager.retryFailed(token);
  }, [token]);

  const notifyLocalChange = useCallback(() => {
    syncManager.notifyLocalChange();
    if (token) {
      syncManager.syncNow(token).catch(() => {});
    }
  }, [token]);

  useEffect(() => {
    syncManager.refreshPendingCount().catch(() => {});
    if (token) {
      syncManager.syncNow(token).catch(() => {});
    }
  }, [token]);

  useEffect(() => {
    if (!token) return;
    return subscribeReconnect(() => {
      syncManager.syncNow(token);
    });
  }, [token]);

  return (
    <SyncContext.Provider value={{ ...snapshot, triggerSync, retryFailed, notifyLocalChange }}>
      {children}
    </SyncContext.Provider>
  );
}

export function useSync(): SyncContextValue {
  const ctx = useContext(SyncContext);
  if (!ctx) throw new Error('useSync must be used within SyncProvider');
  return ctx;
}
