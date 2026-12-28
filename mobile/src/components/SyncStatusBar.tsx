import React from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { useSync } from '@/sync/SyncContext';
import { theme } from '@/theme';

export function SyncStatusBar() {
  const { status, pendingCount, triggerSync } = useSync();

  const config = (() => {
    if (status === 'waking') {
      return { bg: theme.warningSoft, fg: theme.warning, label: 'Waking server...' };
    }
    if (status === 'syncing') {
      return { bg: theme.primarySoft, fg: theme.primary, label: 'Syncing...' };
    }
    if (status === 'offline') {
      return {
        bg: theme.warningSoft,
        fg: theme.warning,
        label: pendingCount > 0 ? `Offline · ${pendingCount} saved locally` : 'Offline · Saved locally',
      };
    }
    if (status === 'error') {
      return {
        bg: theme.dangerSoft,
        fg: theme.danger,
        label: pendingCount > 0 ? `Sync retry (${pendingCount} pending)` : 'Tap to retry sync',
      };
    }
    if (pendingCount > 0) {
      return { bg: theme.primarySoft, fg: theme.primary, label: `${pendingCount} pending sync` };
    }
    return { bg: theme.successSoft, fg: theme.success, label: 'All synced' };
  })();

  return (
    <Pressable onPress={() => triggerSync()} style={[styles.chip, { backgroundColor: config.bg }]}>
      {status === 'syncing' || status === 'waking' ? (
        <ActivityIndicator size="small" color={config.fg} />
      ) : (
        <View style={[styles.dot, { backgroundColor: config.fg }]} />
      )}
      <Text style={[styles.label, { color: config.fg }]}>{config.label}</Text>
      <Ionicons name="refresh" size={12} color={config.fg} />
    </Pressable>
  );
}

const styles = StyleSheet.create({
  chip: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    paddingHorizontal: 10,
    paddingVertical: 5,
    borderRadius: 999,
  },
  dot: {
    width: 7,
    height: 7,
    borderRadius: 4,
  },
  label: {
    fontSize: 11,
    fontWeight: '600',
  },
});
