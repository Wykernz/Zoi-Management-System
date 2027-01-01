import React, { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { AppState, Platform } from 'react-native';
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
  discardFailed: () => Promise<void>;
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
    authExpired: false,
    lastTiming: null,
    dataVersion: 0,
  });

  useEffect(() => {
    const unsub = syncManager.subscribe(setSnapshot);
    return () => {
      unsub();
      syncManager.dispose();
    };
  }, []);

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

  const discardFailed = useCallback(async () => {
    await syncManager.discardFailed();
  }, []);

  const notifyLocalChange = useCallback(() => {
    // Immediate 0ms local UI refresh; 120ms coalesced push for near-realtime online persistence
    syncManager.notifyLocalChange();
    if (token && autoSyncEnabled) {
      syncManager.scheduleSync(token, 120);
    }
  }, [token, autoSyncEnabled]);

  useEffect(() => {
    syncManager.refreshPendingCount().catch(() => {});
    if (!token) {
      syncManager.dispose();
      return;
    }
    if (autoSyncEnabled) {
      syncManager.scheduleSync(token, 300);
    }
  }, [token, autoSyncEnabled]);

  useEffect(() => {
    if (!token || !autoSyncEnabled) return;
    return subscribeReconnect(() => {
      syncManager.scheduleSync(token, 350);
    });
  }, [token, autoSyncEnabled]);

  // Lightweight foreground polling fallback (8s) so updates arrive quickly on iOS WebKit;
  // SyncManager's single-flight lock guarantees polls never overlap.
  useEffect(() => {
    if (!token || !autoSyncEnabled) return;
    const interval = setInterval(() => {
      const isForeground =
        Platform.OS === 'web'
          ? typeof document === 'undefined' || document.visibilityState === 'visible'
          : AppState.currentState === 'active';
      if (isForeground) {
        syncManager.scheduleSync(token, 150);
      }
    }, 8_000);
    return () => clearInterval(interval);
  }, [token, autoSyncEnabled]);

  const value = useMemo<SyncContextValue>(
    () => ({
      ...snapshot,
      autoSyncEnabled,
      setAutoSyncEnabled,
      triggerSync,
      retryFailed,
      discardFailed,
      notifyLocalChange,
    }),
    [snapshot, autoSyncEnabled, setAutoSyncEnabled, triggerSync, retryFailed, discardFailed, notifyLocalChange],
  );

  return <SyncContext.Provider value={value}>{children}</SyncContext.Provider>;
}

export function useSync(): SyncContextValue {
  const ctx = useContext(SyncContext);
  if (!ctx) throw new Error('useSync must be used within SyncProvider');
  return ctx;
}
