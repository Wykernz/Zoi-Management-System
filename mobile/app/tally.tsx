import React, { useCallback, useEffect, useState } from 'react';
import {
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { Ionicons } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import { useSync } from '@/sync/SyncContext';
import { localDb } from '@/db';
import { LiquidBackdrop } from '@/components/LiquidBackdrop';
import { SyncStatusBar } from '@/components/SyncStatusBar';
import { ProductTallyCard } from '@/components/ProductTallyCard';
import { glassCardDark, glassInput, theme } from '@/theme';
import { useResponsive } from '@/utils/responsive';
import { hapticLight } from '@/utils/haptics';
import type { Order, OrderItem } from '@/types/models';

export default function ProductTallyScreen() {
  const router = useRouter();
  const { dataVersion, triggerSync, status } = useSync();
  const { contentStyle } = useResponsive();
  const [orders, setOrders] = useState<Order[]>([]);
  const [orderItems, setOrderItems] = useState<OrderItem[]>([]);
  const [search, setSearch] = useState('');

  const loadLocal = useCallback(async () => {
    const [loadedOrders, loadedItems] = await Promise.all([
      localDb.list<Order>('orders'),
      localDb.list<OrderItem>('order_items'),
    ]);
    setOrders(loadedOrders);
    setOrderItems(loadedItems);
  }, []);

  useEffect(() => {
    loadLocal();
  }, [loadLocal, dataVersion]);

  return (
    <LiquidBackdrop>
      <SafeAreaView style={styles.safe} edges={['top', 'bottom']}>
        <View style={styles.header}>
          <Pressable
            onPress={() => {
              hapticLight();
              if (router.canGoBack()) router.back();
              else router.replace('/(tabs)');
            }}
            style={styles.backBtn}
            accessibilityRole="button"
            accessibilityLabel="Back to dashboard"
          >
            <Ionicons name="chevron-back" size={20} color="#FFFFFF" />
          </Pressable>

          <View style={{ flex: 1 }}>
            <Text style={styles.title} numberOfLines={1}>Product Tally</Text>
            <Text style={styles.subtitle} numberOfLines={1}>Ordered quantities per product</Text>
          </View>

          <SyncStatusBar />
        </View>

        <ScrollView
          contentContainerStyle={[styles.body, contentStyle]}
          keyboardShouldPersistTaps="handled"
          refreshControl={
            <RefreshControl
              refreshing={status === 'syncing'}
              onRefresh={triggerSync}
              tintColor={theme.primary}
            />
          }
        >
          <View style={styles.searchWrap}>
            <Ionicons name="search" size={16} color={theme.muted} />
            <TextInput
              value={search}
              onChangeText={setSearch}
              placeholder="Search product or variant..."
              placeholderTextColor={theme.muted}
              style={styles.searchInput}
              returnKeyType="search"
            />
            {search.length > 0 ? (
              <Pressable onPress={() => setSearch('')} hitSlop={8}>
                <Ionicons name="close-circle" size={17} color={theme.muted} />
              </Pressable>
            ) : null}
          </View>

          <ProductTallyCard
            orders={orders}
            orderItems={orderItems}
            searchQuery={search}
          />
        </ScrollView>
      </SafeAreaView>
    </LiquidBackdrop>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: 'transparent' },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    paddingHorizontal: 16,
    paddingVertical: 12,
  },
  backBtn: {
    ...glassCardDark,
    width: 44,
    height: 44,
    alignItems: 'center',
    justifyContent: 'center',
  },
  title: {
    fontSize: 20,
    fontWeight: '700',
    color: theme.ink,
    letterSpacing: -0.3,
  },
  subtitle: {
    fontSize: 12,
    color: theme.muted,
  },
  body: {
    padding: 16,
    gap: 12,
    paddingBottom: 40,
  },
  searchWrap: {
    ...glassInput,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    paddingHorizontal: 14,
    minHeight: 46,
  },
  searchInput: {
    flex: 1,
    color: theme.ink,
    fontSize: 14,
    paddingVertical: 10,
  },
});
