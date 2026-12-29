import React, { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { useAuth } from '@/auth/AuthContext';
import { localDb } from '@/db';
import { syncManager, type SyncSnapshot } from './SyncManager';
import { subscribeReconnect } from './reconnect';

const AUTO_SYNC_KEY = 'auto_sync_enabled';

interface SyncContextValue extends SyncSnapshot {
  autoSyncEnabled: boolean;
  setAutoSyncEnabled: (enabled: boolean) => Promise<void>;
  triggerSync: () => Promise<void>;
  retryFailed: () => Promise<void>;
  notifyLocalChange: () => void;
}

const SyncContext = createContext<SyncContextValue | null>(null);

export function SyncProvider({ children }: { children: React.ReactNode }) {
  const { token } = useAuth();
  const [autoSyncEnabled, setAutoSyncState] = useState(true);
  const [snapshot, setSnapshot] = useState<SyncSnapshot>({
    status: 'idle',
    pendingCount: 0,
    failedCount: 0,
    lastSyncedAt: null,
    lastError: null,
    dataVersion: 0,
  });

  useEffect(() => syncManager.subscribe(setSnapshot), []);

  useEffect(() => {
    localDb
      .getMeta(AUTO_SYNC_KEY)
      .then((val) => {
        if (val === 'false') setAutoSyncState(false);
      })
      .catch(() => {});
  }, []);

  const setAutoSyncEnabled = useCallback(async (enabled: boolean) => {
    setAutoSyncState(enabled);
    await localDb.setMeta(AUTO_SYNC_KEY, enabled ? 'true' : 'false');
    if (enabled && token) {
      syncManager.syncNow(token).catch(() => {});
    }
  }, [token]);

  const triggerSync = useCallback(async () => {
    if (!token) return;
    await syncManager.syncNow(token);
  }, [token]);

  const retryFailed = useCallback(async () => {
    await syncManager.retryFailed(token);
  }, [token]);

  const notifyLocalChange = useCallback(() => {
    syncManager.notifyLocalChange();
    if (token && autoSyncEnabled) {
      syncManager.syncNow(token).catch(() => {});
    }
  }, [token, autoSyncEnabled]);

  useEffect(() => {
    syncManager.refreshPendingCount().catch(() => {});
    if (token && autoSyncEnabled) {
      syncManager.syncNow(token).catch(() => {});
    }
  }, [token, autoSyncEnabled]);

  useEffect(() => {
    if (!token || !autoSyncEnabled) return;
    return subscribeReconnect(() => {
      syncManager.syncNow(token);
    });
  }, [token, autoSyncEnabled]);

  return (
    <SyncContext.Provider
      value={{
        ...snapshot,
        autoSyncEnabled,
        setAutoSyncEnabled,
        triggerSync,
        retryFailed,
        notifyLocalChange,
      }}
    >
      {children}
    </SyncContext.Provider>
  );
}

export function useSync(): SyncContextValue {
  const ctx = useContext(SyncContext);
  if (!ctx) throw new Error('useSync must be used within SyncProvider');
  return ctx;
}
