import React from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { useSync } from '@/sync/SyncContext';
import { glassCardDark } from '@/theme';

export function SyncStatusBar() {
  const { status, pendingCount, triggerSync } = useSync();

  const config = (() => {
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
        label: pendingCount > 0 ? `Offline · ${pendingCount}` : 'Offline',
      };
    }
    if (status === 'error') {
      return {
        dot: '#F87171',
        fg: '#FEE2E2',
        label: pendingCount > 0 ? `Retry (${pendingCount})` : 'Retry sync',
      };
    }
    if (pendingCount > 0) {
      return { dot: '#60A5FA', fg: '#DBEAFE', label: `${pendingCount} pending` };
    }
    return { dot: '#4ADE80', fg: '#FFFFFF', label: 'All synced' };
  })();

  return (
    <Pressable onPress={() => triggerSync()} style={styles.chip}>
      {status === 'syncing' || status === 'waking' ? (
        <ActivityIndicator size="small" color={config.fg} />
      ) : (
        <View style={[styles.dot, { backgroundColor: config.dot }]} />
      )}
      <Text style={[styles.label, { color: config.fg }]}>{config.label}</Text>
      <Ionicons name="refresh" size={12} color={config.fg} />
    </Pressable>
  );
}

const styles = StyleSheet.create({
  chip: {
    ...glassCardDark,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    paddingHorizontal: 11,
    paddingVertical: 6,
  },
  dot: {
    width: 7,
    height: 7,
    borderRadius: 4,
  },
  label: {
    fontSize: 11,
    fontWeight: '600',
    letterSpacing: -0.1,
  },
});
