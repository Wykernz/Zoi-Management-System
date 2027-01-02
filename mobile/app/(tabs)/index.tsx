import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { SafeAreaView, useSafeAreaInsets } from 'react-native-safe-area-context';
import { Ionicons } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import { useAuth } from '@/auth/AuthContext';
import { useSync } from '@/sync/SyncContext';
import { ACTIVE_FULFILLMENT_KEYS, computeDashboardKpis, localDb } from '@/db';
import { ScreenHeader } from '@/components/ScreenHeader';
import { LiquidBackdrop } from '@/components/LiquidBackdrop';
import { GlassSurface } from '@/components/GlassSurface';
import { ProductTallyCard } from '@/components/ProductTallyCard';
import { SkeletonCard } from '@/components/SkeletonCard';
import { formatMoney, glassCard, glassCardDark, glassPill, glassPillActive, theme } from '@/theme';
import { manilaWeekBounds } from '@/utils/datetime';
import { useResponsive } from '@/utils/responsive';
import { hapticLight } from '@/utils/haptics';
import type {
  Customer,
  DashboardKpis,
  Expense,
  InventoryItem,
  Order,
  OrderFulfillmentStep,
  OrderItem,
} from '@/types/models';

type RecentOrderRowData = Order & { customerName: string; progress: number };

export default function DashboardScreen() {
  const { user, isCloudConnected } = useAuth();
  const { dataVersion, triggerSync, status } = useSync();
  const { kpiBasis, contentStyle, isDesktop, isCompact } = useResponsive();
  const insets = useSafeAreaInsets();
  const router = useRouter();
  const mountedRef = useRef(true);

  const [kpis, setKpis] = useState<DashboardKpis | null>(null);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [kpiRange, setKpiRange] = useState<'week' | 'month' | 'all' | null>(null);
  const [selectedDayIdx, setSelectedDayIdx] = useState<number | null>(null);
  const [orders, setOrders] = useState<Order[]>([]);
  const [orderItems, setOrderItems] = useState<OrderItem[]>([]);
  const [recentOrders, setRecentOrders] = useState<RecentOrderRowData[]>([]);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const loadLocal = useCallback(async () => {
    try {
      const [loadedOrders, loadedItems, expenses, inventory, customers, steps] = await Promise.all([
        localDb.list<Order>('orders'),
        localDb.list<OrderItem>('order_items'),
        localDb.list<Expense>('expenses'),
        localDb.list<InventoryItem>('inventory_items'),
        localDb.list<Customer>('customers'),
        localDb.list<OrderFulfillmentStep>('order_fulfillment_steps'),
      ]);

      if (!mountedRef.current) return;

      setLoadError(null);
      setOrders(loadedOrders);
      setOrderItems(loadedItems);
      setKpis(computeDashboardKpis(loadedOrders, expenses, inventory, steps));

      const customerMap = new Map(customers.map((c) => [c.id, c.name]));
      const stepsByOrder = new Map<string, OrderFulfillmentStep[]>();
      steps.forEach((s) => {
        if (!ACTIVE_FULFILLMENT_KEYS.has(s.step_key)) return;
        const list = stepsByOrder.get(s.order_id) ?? [];
        list.push(s);
        stepsByOrder.set(s.order_id, list);
      });

      const chronological = [...loadedOrders].sort((a, b) =>
        (a.created_at ?? a.updated_at).localeCompare(b.created_at ?? b.updated_at),
      );
      const labelMap = new Map<string, string>();
      chronological.forEach((o, idx) => {
        labelMap.set(o.id, /^Order\s+\d+$/i.test(o.order_reference) ? o.order_reference : `Order ${idx + 1}`);
      });

      const sorted = [...loadedOrders]
        .sort((a, b) => (b.created_at ?? b.updated_at).localeCompare(a.created_at ?? a.updated_at))
        .slice(0, 6)
        .map((o) => {
          const orderSteps = stepsByOrder.get(o.id) ?? [];
          const done = orderSteps.filter((s) => s.is_completed).length;
          const progress = orderSteps.length > 0 ? Math.round((done / orderSteps.length) * 100) : 0;
          return {
            ...o,
            order_reference: labelMap.get(o.id) ?? o.order_reference,
            customerName: customerMap.get(o.customer_id) ?? 'Customer',
            progress,
          };
        });
      setRecentOrders(sorted);
    } catch {
      if (mountedRef.current) {
        setLoadError('Unable to read local dashboard data. Pull down or tap Retry.');
      }
    }
  }, []);

  useEffect(() => {
    loadLocal();
  }, [loadLocal, dataVersion]);

  const { trend, maxTrend, trendTotal14d, trendOrders14d } = useMemo(() => {
    const t = kpis?.trend ?? [];
    return {
      trend: t,
      maxTrend: Math.max(1, ...t.map((p) => p.sales)),
      trendTotal14d: t.reduce((sum, p) => sum + p.sales, 0),
      trendOrders14d: t.reduce((sum, p) => sum + p.orders, 0),
    };
  }, [kpis]);

  const weekRangeLabel = useMemo(() => manilaWeekBounds().label, []);
  const effectiveRange: 'week' | 'month' | 'all' =
    kpiRange ??
    ((kpis?.sales_this_week ?? 0) > 0
      ? 'week'
      : (kpis?.sales_all_time ?? 0) > 0
        ? 'all'
        : 'week');
  const displaySales =
    effectiveRange === 'week'
      ? kpis?.sales_this_week
      : effectiveRange === 'all'
        ? kpis?.sales_all_time
        : kpis?.sales_this_month;
  const displayExpenses =
    effectiveRange === 'week'
      ? kpis?.expenses_this_week
      : effectiveRange === 'all'
        ? kpis?.expenses_all_time
        : kpis?.expenses_this_month;
  const displayProfit =
    effectiveRange === 'week'
      ? kpis?.net_profit_this_week
      : effectiveRange === 'all'
        ? kpis?.net_profit_all_time
        : kpis?.net_profit_this_month;
  const salesCardLabel =
    effectiveRange === 'week'
      ? 'Sales (This Week)'
      : effectiveRange === 'all'
        ? 'Total Sales'
        : 'Sales (Month)';
  const salesCardSub =
    effectiveRange === 'week'
      ? `${kpis?.orders_this_week ?? 0} orders · ${weekRangeLabel}`
      : `${kpis?.total_orders ?? 0} active orders`;
  const expensesCardLabel =
    effectiveRange === 'week'
      ? 'Expenses (Week)'
      : effectiveRange === 'all'
        ? 'Total Expenses'
        : 'Expenses (Month)';
  const profitCardLabel =
    effectiveRange === 'week'
      ? 'Net Profit (Week)'
      : effectiveRange === 'all'
        ? 'Net Profit (All)'
        : 'Net Profit (Month)';
  const selectedDay = selectedDayIdx !== null ? trend[selectedDayIdx] ?? null : null;

  const openOrders = useCallback(() => router.push('/(tabs)/orders'), [router]);
  const openInventory = useCallback(() => router.push('/(tabs)/inventory'), [router]);
  const openTally = useCallback(() => router.push('/tally'), [router]);

  const bottomPadding = Math.max(108, insets.bottom + 98);

  return (
    <LiquidBackdrop>
      <SafeAreaView style={styles.safe} edges={['top']}>
        <ScreenHeader
          title="Dashboard"
          subtitle={`Hi, ${user?.name?.split(' ')[0] ?? 'Owner'}`}
          right={
            <Pressable
              onPress={() => router.push('/login')}
              style={styles.logoutBtn}
              accessibilityRole="button"
              accessibilityLabel={isCloudConnected ? 'Cloud sync settings' : 'Connect cloud sync'}
            >
              <Ionicons
                name={isCloudConnected ? 'cloud-done-outline' : 'cloud-outline'}
                size={18}
                color={isCloudConnected ? '#4ADE80' : '#E5E7EB'}
              />
            </Pressable>
          }
        />

        <ScrollView
          contentContainerStyle={[styles.body, contentStyle, { paddingBottom: bottomPadding }]}
          showsVerticalScrollIndicator={false}
          refreshControl={
            <RefreshControl refreshing={status === 'syncing'} onRefresh={triggerSync} tintColor={theme.primary} />
          }
        >
          {loadError ? (
            <View style={styles.errorBanner}>
              <Text style={styles.errorText}>{loadError}</Text>
              <Pressable onPress={loadLocal} style={styles.retryBtn}>
                <Text style={styles.retryBtnText}>Retry</Text>
              </Pressable>
            </View>
          ) : null}

          {kpis === null && !loadError ? (
            <View style={styles.skeletonGroup}>
              <SkeletonCard />
              <SkeletonCard />
            </View>
          ) : (
            <>
              {/* Period Switcher (This Week / This Month / All Time) */}
              <View style={styles.rangeRow}>
                {(
                  [
                    { key: 'week', label: 'This Week' },
                    { key: 'month', label: 'This Month' },
                    { key: 'all', label: 'All Time' },
                  ] as const
                ).map((item) => {
                  const active = effectiveRange === item.key;
                  return (
                    <Pressable
                      key={item.key}
                      onPress={() => {
                        hapticLight();
                        setKpiRange(item.key);
                      }}
                      style={[styles.rangePill, active && styles.rangePillActive]}
                      accessibilityRole="button"
                      accessibilityState={{ selected: active }}
                    >
                      <Text style={[styles.rangeText, active && styles.rangeTextActive]}>
                        {item.label}
                      </Text>
                    </Pressable>
                  );
                })}
              </View>

              {/* KPI Grid — 2-col on mobile, 4-col on tablet/desktop */}
              <View style={styles.grid}>
                <KpiCard
                  basis={kpiBasis}
                  compact={isCompact}
                  icon="cash-outline"
                  label="Sales Today"
                  value={formatMoney(kpis?.sales_today)}
                  sub={`${kpis?.completed_orders ?? 0} completed`}
                  tone="primary"
                />
                <KpiCard
                  basis={kpiBasis}
                  compact={isCompact}
                  icon="trending-up-outline"
                  label={salesCardLabel}
                  value={formatMoney(displaySales)}
                  sub={salesCardSub}
                  tone="accent"
                />
                <KpiCard
                  basis={kpiBasis}
                  compact={isCompact}
                  icon="wallet-outline"
                  label={expensesCardLabel}
                  value={formatMoney(displayExpenses)}
                  sub={`Today: ${formatMoney(kpis?.expenses_today)}`}
                  tone="warning"
                />
                <KpiCard
                  basis={kpiBasis}
                  compact={isCompact}
                  icon="sparkles-outline"
                  label={profitCardLabel}
                  value={formatMoney(displayProfit)}
                  sub={`Unpaid: ${formatMoney(kpis?.unpaid_balance_total)}`}
                  tone={(displayProfit ?? 0) >= 0 ? 'success' : 'danger'}
                />
              </View>

              {/* Quick Status Row */}
              <View style={styles.statusRow}>
                <Pressable onPress={openOrders} style={styles.miniCard} accessibilityRole="button">
                  <Text style={styles.miniVal}>{kpis?.pending_orders ?? 0}</Text>
                  <Text style={styles.miniLbl} numberOfLines={1}>Pending Orders</Text>
                </Pressable>
                <Pressable onPress={openOrders} style={styles.miniCard} accessibilityRole="button">
                  <Text style={styles.miniVal}>{kpis?.unpaid_orders_count ?? 0}</Text>
                  <Text style={styles.miniLbl} numberOfLines={1}>Unpaid Orders</Text>
                </Pressable>
                <Pressable onPress={openInventory} style={styles.miniCard} accessibilityRole="button">
                  <Text style={[styles.miniVal, (kpis?.low_stock_count ?? 0) > 0 && { color: theme.danger }]}>
                    {kpis?.low_stock_count ?? 0}
                  </Text>
                  <Text style={styles.miniLbl} numberOfLines={1}>Low Stock</Text>
                </Pressable>
              </View>

              {/* Responsive 2-column layout on desktop (>1024px), stacked on mobile/tablet */}
              <View style={isDesktop ? styles.desktopSplit : styles.stackedCol}>
                <View style={isDesktop ? styles.desktopCol : undefined}>
                  <ProductTallyCard
                    orders={orders}
                    orderItems={orderItems}
                    compact
                    onOpenFull={openTally}
                  />
                </View>

                <View style={[styles.stackedCol, isDesktop && styles.desktopCol]}>
                  {/* 14-Day Sales Chart */}
                  <View style={styles.card}>
                    <View style={styles.rowBetween}>
                      <View style={{ flex: 1, minWidth: 0 }}>
                        <Text style={styles.cardTitle}>14-Day Sales Trend</Text>
                        <Text style={styles.cardSub} numberOfLines={1}>
                          {selectedDay
                            ? `${selectedDay.label}: ${formatMoney(selectedDay.sales)} (${selectedDay.orders} ${selectedDay.orders === 1 ? 'order' : 'orders'})`
                            : `${formatMoney(trendTotal14d)} across ${trendOrders14d} ${trendOrders14d === 1 ? 'order' : 'orders'}`}
                        </Text>
                      </View>
                      {selectedDay ? (
                        <Pressable onPress={() => setSelectedDayIdx(null)} hitSlop={8}>
                          <Text style={styles.link}>Reset</Text>
                        </Pressable>
                      ) : null}
                    </View>
                    <View style={styles.chart}>
                      {trend.map((point, idx) => {
                        const h = point.sales > 0 ? Math.max(10, Math.round((point.sales / maxTrend) * 100)) : 5;
                        const isSelected = selectedDayIdx === idx;
                        return (
                          <Pressable
                            key={point.date}
                            onPress={() => {
                              hapticLight();
                              setSelectedDayIdx(isSelected ? null : idx);
                            }}
                            style={styles.barCol}
                            accessibilityRole="button"
                            accessibilityLabel={`${point.label}: ${formatMoney(point.sales)}`}
                          >
                            <View
                              style={[
                                styles.bar,
                                {
                                  height: `${h}%`,
                                  backgroundColor: isSelected
                                    ? theme.accent
                                    : point.sales > 0
                                      ? theme.primary
                                      : theme.surfaceAlt,
                                },
                              ]}
                            />
                          </Pressable>
                        );
                      })}
                    </View>
                    {trend.length >= 14 ? (
                      <View style={styles.chartAxis}>
                        <Text style={styles.axisLbl}>{trend[0].label}</Text>
                        <Text style={styles.axisLbl}>{trend[6].label}</Text>
                        <Text style={styles.axisLbl}>Today</Text>
                      </View>
                    ) : null}
                  </View>

                  {/* Recent Orders */}
                  <View style={styles.card}>
                    <View style={styles.rowBetween}>
                      <Text style={styles.cardTitle}>Recent Orders</Text>
                      <Pressable onPress={openOrders} hitSlop={8}>
                        <Text style={styles.link}>View all →</Text>
                      </Pressable>
                    </View>

                    {recentOrders.length === 0 ? (
                      <Text style={styles.empty}>No orders yet. Create one in the Orders tab.</Text>
                    ) : (
                      recentOrders.map((order) => (
                        <RecentOrderRow key={order.id} order={order} onPress={openOrders} />
                      ))
                    )}
                  </View>
                </View>
              </View>
            </>
          )}
        </ScrollView>
      </SafeAreaView>
    </LiquidBackdrop>
  );
}

const RecentOrderRow = React.memo(function RecentOrderRow({
  order,
  onPress,
}: {
  order: RecentOrderRowData;
  onPress: () => void;
}) {
  return (
    <Pressable onPress={onPress} style={styles.orderRow} accessibilityRole="button">
      <View style={{ flex: 1, minWidth: 0, gap: 4, paddingRight: 10 }}>
        <Text style={styles.orderCustomer} numberOfLines={1}>
          {order.customerName}
        </Text>
        <View style={styles.refRow}>
          <View style={styles.orderNumPill}>
            <Text style={styles.orderNumText}>#{order.order_reference}</Text>
          </View>
          <Text style={styles.orderMeta} numberOfLines={1}>
            {order.fulfillment_type === 'delivery' ? 'Delivery' : 'Pickup'} · {order.progress}% checklist
          </Text>
          {order._pending ? <Text style={styles.pendingTag}>Syncing</Text> : null}
        </View>
      </View>
      <Text style={styles.orderTotal}>{formatMoney(order.total_amount)}</Text>
    </Pressable>
  );
});

const KpiCard = React.memo(function KpiCard({
  icon,
  label,
  value,
  sub,
  tone,
  basis,
  compact = false,
}: {
  icon: React.ComponentProps<typeof Ionicons>['name'];
  label: string;
  value: string;
  sub: string;
  tone: 'primary' | 'accent' | 'warning' | 'success' | 'danger';
  basis: '23%' | '47%';
  compact?: boolean;
}) {
  const accentColor =
    tone === 'accent'
      ? theme.accent
      : tone === 'warning'
        ? theme.warning
        : tone === 'success'
          ? theme.success
          : tone === 'danger'
            ? theme.danger
            : theme.primary;
  return (
    <GlassSurface
      intensity={44}
      borderRadius={22}
      style={[styles.kpiWrap, { flexBasis: basis }]}
      contentStyle={[styles.kpiContent, compact && styles.kpiContentCompact]}
    >
      <View style={styles.kpiHeaderRow}>
        <View style={[styles.kpiIconBadge, { borderColor: accentColor }]}>
          <Ionicons name={icon} size={compact ? 16 : 18} color={accentColor} />
        </View>
        <Text style={styles.kpiLabel} numberOfLines={1}>{label}</Text>
      </View>
      <Text
        style={[styles.kpiValue, compact && styles.kpiValueCompact]}
        numberOfLines={1}
        adjustsFontSizeToFit
        minimumFontScale={0.78}
      >
        {value}
      </Text>
      <Text style={styles.kpiSub} numberOfLines={1}>{sub}</Text>
    </GlassSurface>
  );
});

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: 'transparent' },
  logoutBtn: {
    ...glassCardDark,
    width: 44,
    height: 44,
    alignItems: 'center',
    justifyContent: 'center',
  },
  body: { padding: 16, gap: 12 },
  skeletonGroup: { gap: 12 },
  errorBanner: {
    ...glassCard,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 10,
    padding: 14,
    borderColor: 'rgba(248, 113, 113, 0.45)',
  },
  errorText: { flex: 1, fontSize: 12, color: theme.danger, fontWeight: '600' },
  retryBtn: {
    ...glassPillActive,
    paddingHorizontal: 14,
    paddingVertical: 8,
    minHeight: 36,
    justifyContent: 'center',
  },
  retryBtnText: { fontSize: 12, fontWeight: '700', color: '#140B08' },
  rangeRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  rangePill: {
    ...glassPill,
    paddingHorizontal: 14,
    paddingVertical: 7,
    minHeight: 36,
    justifyContent: 'center',
  },
  rangePillActive: {
    ...glassPillActive,
  },
  rangeText: { fontSize: 12, fontWeight: '600', color: theme.muted },
  rangeTextActive: { color: '#140B08', fontWeight: '700' },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  kpiWrap: {
    flexBasis: '47%',
    flexGrow: 1,
    minWidth: 135,
  },
  kpiContent: {
    padding: 15,
    gap: 6,
  },
  kpiContentCompact: {
    padding: 12,
    gap: 5,
  },
  kpiHeaderRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
  },
  kpiIconBadge: {
    width: 34,
    height: 34,
    borderRadius: 12,
    backgroundColor: 'rgba(247, 233, 178, 0.10)',
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  kpiLabel: { fontSize: 11, fontWeight: '600', color: theme.muted, flex: 1 },
  kpiValue: { fontSize: 19, fontWeight: '700', color: theme.ink, letterSpacing: -0.4 },
  kpiValueCompact: { fontSize: 16 },
  kpiSub: { fontSize: 11, color: theme.muted },
  statusRow: { flexDirection: 'row', gap: 10 },
  miniCard: {
    ...glassCard,
    flex: 1,
    borderRadius: 20,
    padding: 14,
    alignItems: 'center',
    minHeight: 68,
    justifyContent: 'center',
  },
  miniVal: { fontSize: 20, fontWeight: '700', color: theme.ink, letterSpacing: -0.4 },
  miniLbl: { fontSize: 10, fontWeight: '600', color: theme.muted, marginTop: 2 },
  desktopSplit: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 14,
  },
  desktopCol: {
    flex: 1,
    minWidth: 0,
  },
  stackedCol: {
    gap: 12,
  },
  card: {
    ...glassCard,
    padding: 18,
  },
  cardTitle: { fontSize: 15, fontWeight: '700', color: theme.ink, letterSpacing: -0.2 },
  cardSub: { fontSize: 11, color: theme.muted, marginTop: 2 },
  chart: { flexDirection: 'row', alignItems: 'flex-end', height: 110, gap: 5, marginTop: 14 },
  barCol: { flex: 1, height: '100%', justifyContent: 'flex-end' },
  bar: { width: '100%', borderRadius: 999 },
  chartAxis: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    marginTop: 6,
  },
  axisLbl: { fontSize: 10, color: theme.muted, fontWeight: '600' },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 8, gap: 8 },
  link: { fontSize: 12, fontWeight: '600', color: theme.accent },
  empty: { fontSize: 13, color: theme.muted, textAlign: 'center', paddingVertical: 16 },
  orderRow: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingVertical: 12,
    borderTopWidth: 1,
    borderTopColor: 'rgba(247, 233, 178, 0.12)',
  },
  refRow: { flexDirection: 'row', alignItems: 'center', flexWrap: 'wrap', gap: 6 },
  orderCustomer: { fontSize: 15, fontWeight: '700', color: '#FFFFFF', letterSpacing: -0.2 },
  orderNumPill: {
    paddingHorizontal: 7,
    paddingVertical: 1.5,
    borderRadius: 999,
    backgroundColor: 'rgba(148, 163, 184, 0.14)',
    borderWidth: 1,
    borderColor: 'rgba(148, 163, 184, 0.22)',
  },
  orderNumText: { fontSize: 10, fontWeight: '600', color: 'rgba(226, 232, 240, 0.72)' },
  pendingTag: {
    fontSize: 9,
    fontWeight: '700',
    color: theme.warning,
    backgroundColor: theme.warningSoft,
    paddingHorizontal: 7,
    paddingVertical: 2,
    borderRadius: 999,
  },
  orderMeta: { fontSize: 11, color: theme.muted },
  orderTotal: { fontSize: 15, fontWeight: '700', color: '#FFFFFF' },
});
