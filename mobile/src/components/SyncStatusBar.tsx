import React, { useEffect, useState } from 'react';
import {
  ActivityIndicator,
  Modal,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Switch,
  Text,
  View,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import { useAuth } from '@/auth/AuthContext';
import { useSync } from '@/sync/SyncContext';
import { localDb } from '@/db';
import { getStorageDiagnostics, type WebStorageDiagnostics } from '@/db/storageHealth';
import { AppButton } from './AppButton';
import { formatManilaDateTime, glassCardDark, glassModal, theme } from '@/theme';

function humanizeSyncError(raw: string): string {
  const lower = (raw || '').toLowerCase();
  if (lower.includes('23505') || lower.includes('unique constraint') || lower.includes('duplicate key')) {
    return 'A matching record already exists on the server. Tap Retry to reconcile.';
  }
  if (lower.includes('23503') || lower.includes('foreign key constraint')) {
    return 'A linked record (such as customer or order) has not synced yet.';
  }
  if (lower.includes('25p02') || lower.includes('transaction is aborted')) {
    return 'Temporary database transaction conflict. Tap Retry to sync again.';
  }
  if (lower.includes('sqlstate') || lower.includes('insert into') || lower.includes('select *')) {
    return 'Unable to sync this item right now. Tap Retry when online.';
  }
  return raw || 'Unable to sync this item right now.';
}

export function SyncStatusBar() {
  const router = useRouter();
  const { isCloudConnected, disconnectCloud } = useAuth();
  const {
    status,
    pendingCount,
    failedCount,
    lastSyncedAt,
    lastError,
    authExpired,
    lastTiming,
    autoSyncEnabled,
    setAutoSyncEnabled,
    triggerSync,
    retryFailed,
    discardFailed,
  } = useSync();
  const [open, setOpen] = useState(false);
  const [swReady, setSwReady] = useState<boolean | null>(null);
  const [storageDiag, setStorageDiag] = useState<WebStorageDiagnostics | null>(null);
  const [failedItems, setFailedItems] = useState<Array<{ id: string; entity: string; error: string }>>([]);

  useEffect(() => {
    if (Platform.OS !== 'web' || typeof navigator === 'undefined' || !('serviceWorker' in navigator)) {
      return;
    }
    const update = () => setSwReady(Boolean(navigator.serviceWorker.controller));
    update();
    navigator.serviceWorker.addEventListener('controllerchange', update);
    return () => {
      navigator.serviceWorker.removeEventListener('controllerchange', update);
    };
  }, []);

  useEffect(() => {
    if (open) {
      localDb.getFailedItems().then(setFailedItems).catch(() => setFailedItems([]));
      if (Platform.OS === 'web') {
        getStorageDiagnostics().then(setStorageDiag).catch(() => setStorageDiag(null));
      }
    }
  }, [open, failedCount, status]);

  const config = (() => {
    if (!isCloudConnected) {
      return {
        dot: '#94A3B8',
        fg: '#FFFFFF',
        label: pendingCount > 0 ? `Saved offline · ${pendingCount}` : 'Saved offline',
      };
    }
    if (!autoSyncEnabled && status !== 'syncing' && status !== 'waking') {
      return {
        dot: '#FBBF24',
        fg: '#FEF3C7',
        label: pendingCount > 0 ? `Saved offline (${pendingCount})` : 'Sync Paused',
      };
    }
    if (status === 'waking') {
      return { dot: '#FBBF24', fg: '#FEF3C7', label: 'Waking server...' };
    }
    if (status === 'syncing') {
      return { dot: '#60A5FA', fg: '#DBEAFE', label: 'Syncing...' };
    }
    if (status === 'offline') {
      return {
        dot: '#FBBF24',
        fg: '#FEF3C7',
        label: pendingCount > 0 ? `Saved offline · ${pendingCount}` : 'Saved offline',
      };
    }
    if (status === 'failed' || failedCount > 0) {
      return {
        dot: '#F87171',
        fg: '#FEE2E2',
        label: `Needs retry (${failedCount})`,
      };
    }
    if (status === 'error') {
      return {
        dot: '#F87171',
        fg: '#FEE2E2',
        label: pendingCount > 0 ? `Needs retry (${pendingCount})` : 'Needs retry',
      };
    }
    if (pendingCount > 0) {
      return { dot: '#60A5FA', fg: '#DBEAFE', label: `Saved offline (${pendingCount})` };
    }
    return { dot: '#4ADE80', fg: '#FFFFFF', label: 'Live · Synced' };
  })();

  return (
    <>
      <Pressable
        onPress={() => setOpen(true)}
        style={styles.chip}
        accessibilityRole="button"
        accessibilityLabel={`Sync status: ${config.label}`}
      >
        {status === 'syncing' || status === 'waking' ? (
          <ActivityIndicator size="small" color={config.fg} />
        ) : (
          <View style={[styles.dot, { backgroundColor: config.dot }]} />
        )}
        <Text style={[styles.label, { color: config.fg }]}>{config.label}</Text>
        <Ionicons name="chevron-down" size={11} color={config.fg} />
      </Pressable>

      <Modal visible={open} transparent animationType="fade" onRequestClose={() => setOpen(false)}>
        <View style={styles.backdrop}>
          <View style={styles.modal}>
            <View style={styles.headerRow}>
              <Text style={styles.title}>Local &amp; Cloud Sync</Text>
              <AppButton icon="close" variant="icon" onPress={() => setOpen(false)} accessibilityLabel="Close sync status" />
            </View>

            <View style={styles.modeBox}>
              <Ionicons
                name={isCloudConnected ? 'cloud-done-outline' : 'phone-portrait-outline'}
                size={18}
                color={theme.ink}
              />
              <Text style={styles.modeText}>
                {isCloudConnected
                  ? 'Cloud Sync connected (optional backup enabled)'
                  : 'Local-Only mode — all data is safely saved on this device.'}
              </Text>
            </View>

            <View style={styles.statGrid}>
              <View style={styles.stat}>
                <Text style={styles.statVal}>{pendingCount}</Text>
                <Text style={styles.statLbl}>Pending</Text>
              </View>
              <View style={styles.stat}>
                <Text style={[styles.statVal, failedCount > 0 && { color: theme.danger }]}>
                  {failedCount}
                </Text>
                <Text style={styles.statLbl}>Failed</Text>
              </View>
            </View>

            {isCloudConnected ? (
              <View style={styles.toggleRow}>
                <View style={{ flex: 1 }}>
                  <Text style={styles.toggleTitle}>Automatic Background Sync</Text>
                  <Text style={styles.toggleSub}>
                    Pause anytime to work strictly offline and sync manually later.
                  </Text>
                </View>
                <Switch
                  value={autoSyncEnabled}
                  onValueChange={(val) => setAutoSyncEnabled(val)}
                  trackColor={{ false: 'rgba(15,23,42,0.18)', true: theme.success }}
                />
              </View>
            ) : null}

            <Text style={styles.meta}>
              Last synced (Asia/Manila): {formatManilaDateTime(lastSyncedAt)}
            </Text>
            {swReady !== null ? (
              <Text style={[styles.meta, { color: swReady ? theme.success : theme.warning, fontWeight: '600' }]}>
                {swReady
                  ? 'Offline Cache: Ready (works without Wi-Fi)'
                  : 'Offline Cache: Preparing… keep Wi-Fi on for 5s'}
              </Text>
            ) : null}

            {(lastTiming || storageDiag) ? (
              <View style={styles.diagBox}>
                <Text style={styles.diagTitle}>Sync Diagnostics</Text>
                {lastTiming ? (
                  <Text style={styles.diagText}>
                    Queue {lastTiming.queue_wait_ms}ms · TTFB {lastTiming.ttfb_ms}ms · DB {lastTiming.db_ms}ms · Total {lastTiming.total_ms}ms
                  </Text>
                ) : null}
                {storageDiag ? (
                  <Text style={styles.diagText}>
                    Storage: {storageDiag.persisted ? 'Persistent' : 'Best-effort'}
                    {storageDiag.usageMb !== null && storageDiag.quotaMb !== null
                      ? ` · ${storageDiag.usageMb} MB / ${storageDiag.quotaMb} MB`
                      : ''}
                    {` · ${storageDiag.standalone ? 'Standalone PWA' : 'Safari Tab'}`}
                  </Text>
                ) : null}
                {storageDiag?.quotaError ? (
                  <Text style={[styles.diagText, { color: theme.warning }]}>
                    {storageDiag.quotaError}
                  </Text>
                ) : null}
              </View>
            ) : null}

            {lastError && isCloudConnected ? (
              <View style={styles.errorBox}>
                <Text style={styles.errorText}>{humanizeSyncError(lastError)}</Text>
              </View>
            ) : null}

            {failedItems.length > 0 ? (
              <ScrollView style={styles.failedList}>
                {failedItems.map((item) => (
                  <View key={item.id} style={styles.failedRow}>
                    <Text style={styles.failedEntity}>{item.entity.replace(/_/g, ' ')}</Text>
                    <Text style={styles.failedErr}>{humanizeSyncError(item.error)}</Text>
                  </View>
                ))}
              </ScrollView>
            ) : null}

            <View style={styles.actions}>
              {isCloudConnected ? (
                <>
                  {authExpired ? (
                    <AppButton
                      label="Sign In Again"
                      icon="log-in-outline"
                      onPress={() => {
                        setOpen(false);
                        router.push('/login');
                      }}
                    />
                  ) : null}
                  <AppButton
                    label="Disconnect"
                    variant="outline"
                    onPress={async () => {
                      await disconnectCloud();
                      setOpen(false);
                    }}
                  />
                  {failedCount > 0 ? (
                    <>
                      <AppButton
                        label="Clear Stuck"
                        variant="outline"
                        icon="trash-outline"
                        onPress={async () => {
                          await discardFailed();
                          setOpen(false);
                        }}
                      />
                      <AppButton
                        label="Retry Failed"
                        variant="destructive"
                        icon="refresh"
                        onPress={async () => {
                          await retryFailed();
                          setOpen(false);
                        }}
                      />
                    </>
                  ) : null}
                  <AppButton
                    label="Sync Now"
                    icon="cloud-upload-outline"
                    loading={status === 'syncing' || status === 'waking'}
                    onPress={async () => {
                      await triggerSync();
                    }}
                  />
                </>
              ) : (
                <AppButton
                  label="Connect Cloud Account"
                  icon="cloud-outline"
                  fullWidth
                  onPress={() => {
                    setOpen(false);
                    router.push('/login');
                  }}
                />
              )}
            </View>
          </View>
        </View>
      </Modal>
    </>
  );
}

const styles = StyleSheet.create({
  chip: {
    ...glassCardDark,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    paddingHorizontal: 12,
    paddingVertical: 8,
    minHeight: 40,
  },
  dot: { width: 7, height: 7, borderRadius: 4 },
  label: { fontSize: 11, fontWeight: '600', letterSpacing: -0.1 },
  backdrop: {
    flex: 1,
    backgroundColor: 'rgba(0,0,0,0.45)',
    alignItems: 'center',
    justifyContent: 'center',
    padding: 20,
  },
  modal: {
    ...glassModal,
    width: '100%',
    maxWidth: 410,
    padding: 22,
    gap: 12,
  },
  headerRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  title: { fontSize: 19, fontWeight: '700', color: theme.ink },
  modeBox: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    backgroundColor: 'rgba(30, 58, 138, 0.24)',
    padding: 12,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: 'rgba(191, 219, 254, 0.14)',
  },
  modeText: { flex: 1, fontSize: 12, color: theme.ink, fontWeight: '500' },
  statGrid: { flexDirection: 'row', gap: 10 },
  stat: {
    flex: 1,
    borderRadius: 16,
    backgroundColor: 'rgba(30, 58, 138, 0.22)',
    borderWidth: 1,
    borderColor: 'rgba(191, 219, 254, 0.14)',
    padding: 12,
    alignItems: 'center',
  },
  statVal: { fontSize: 22, fontWeight: '700', color: theme.ink },
  statLbl: { fontSize: 11, fontWeight: '600', color: theme.muted, marginTop: 2 },
  toggleRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    paddingVertical: 6,
  },
  toggleTitle: { fontSize: 13, fontWeight: '700', color: theme.ink },
  toggleSub: { fontSize: 11, color: theme.muted, marginTop: 2 },
  meta: { fontSize: 12, color: theme.muted },
  diagBox: {
    backgroundColor: 'rgba(15, 23, 42, 0.35)',
    borderRadius: 12,
    padding: 10,
    gap: 3,
    borderWidth: 1,
    borderColor: 'rgba(191, 219, 254, 0.14)',
  },
  diagTitle: { fontSize: 11, fontWeight: '700', color: theme.ink },
  diagText: { fontSize: 11, color: theme.muted, fontVariant: ['tabular-nums'] },
  errorBox: {
    backgroundColor: theme.dangerSoft,
    borderRadius: 12,
    padding: 10,
    borderWidth: 1,
    borderColor: 'rgba(220,38,38,0.2)',
  },
  errorText: { fontSize: 12, color: theme.danger, fontWeight: '500' },
  failedList: { maxHeight: 130 },
  failedRow: {
    paddingVertical: 8,
    borderTopWidth: 1,
    borderTopColor: 'rgba(191,219,254,0.12)',
  },
  failedEntity: { fontSize: 12, fontWeight: '700', color: theme.ink, textTransform: 'capitalize' },
  failedErr: { fontSize: 11, color: theme.muted, marginTop: 2 },
  actions: { flexDirection: 'row', justifyContent: 'flex-end', flexWrap: 'wrap', gap: 8, marginTop: 4 },
});
