import React, { useMemo, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { computeProductTally, type ProductTallyScope } from '@/db';
import { formatMoney, glassCard, glassPill, glassPillActive, theme } from '@/theme';
import { hapticLight } from '@/utils/haptics';
import type { Order, OrderItem } from '@/types/models';

const SCOPE_OPTIONS: Array<{ key: ProductTallyScope; label: string }> = [
  { key: 'active', label: 'To Make' },
  { key: 'today', label: 'Today' },
  { key: 'all', label: 'All' },
];

interface ProductTallyCardProps {
  orders: Order[];
  orderItems: OrderItem[];
  compact?: boolean;
  searchQuery?: string;
  initialScope?: ProductTallyScope;
  onOpenFull?: () => void;
}

export const ProductTallyCard = React.memo(function ProductTallyCard({
  orders,
  orderItems,
  compact = false,
  searchQuery = '',
  initialScope = 'active',
  onOpenFull,
}: ProductTallyCardProps) {
  const [scope, setScope] = useState<ProductTallyScope>(initialScope);

  const tally = useMemo(
    () => computeProductTally(orders, orderItems, scope),
    [orders, orderItems, scope],
  );

  const filteredRows = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    if (!q) return tally.rows;
    return tally.rows.filter(
      (row) =>
        row.productName.toLowerCase().includes(q) ||
        row.variants.some((v) => v.variantName.toLowerCase().includes(q)),
    );
  }, [tally.rows, searchQuery]);

  const visibleRows = compact ? filteredRows.slice(0, 5) : filteredRows;
  const maxQty = Math.max(1, visibleRows[0]?.totalQty ?? 1);
  const hiddenCount = compact ? Math.max(0, filteredRows.length - visibleRows.length) : 0;

  return (
    <View style={styles.card}>
      <View style={styles.headerRow}>
        <View style={styles.titleWrap}>
          <View style={styles.iconBadge}>
            <Ionicons name="stats-chart" size={16} color={theme.primary} />
          </View>
          <View style={{ flex: 1 }}>
            <Text style={styles.title}>Product Order Tally</Text>
            <Text style={styles.sub}>
              {tally.totalUnits} {tally.totalUnits === 1 ? 'pc' : 'pcs'} · {tally.uniqueProducts}{' '}
              {tally.uniqueProducts === 1 ? 'product' : 'products'} · {tally.matchingOrders}{' '}
              {tally.matchingOrders === 1 ? 'order' : 'orders'}
            </Text>
          </View>
        </View>

        {compact && onOpenFull ? (
          <Pressable
            onPress={() => {
              hapticLight();
              onOpenFull();
            }}
            style={styles.fullBtn}
            accessibilityRole="button"
            accessibilityLabel="Open full product tally"
          >
            <Text style={styles.fullBtnText}>Full tally →</Text>
          </Pressable>
        ) : null}
      </View>

      <View style={styles.filterRow}>
        {SCOPE_OPTIONS.map((opt) => {
          const active = scope === opt.key;
          return (
            <Pressable
              key={opt.key}
              onPress={() => {
                hapticLight();
                setScope(opt.key);
              }}
              style={[styles.pill, active && styles.pillActive]}
              accessibilityRole="button"
              accessibilityState={{ selected: active }}
            >
              <Text style={[styles.pillText, active && styles.pillTextActive]}>{opt.label}</Text>
            </Pressable>
          );
        })}
      </View>

      {visibleRows.length === 0 ? (
        <View style={styles.emptyWrap}>
          <Ionicons name="cafe-outline" size={22} color={theme.muted} />
          <Text style={styles.emptyText}>
            {searchQuery.trim()
              ? 'No products match your search.'
              : scope === 'active'
                ? 'No pending products to prepare right now.'
                : scope === 'today'
                  ? 'No product orders scheduled for today.'
                  : 'No product orders recorded yet.'}
          </Text>
        </View>
      ) : (
        <View style={styles.list}>
          {visibleRows.map((row) => {
            const pct = Math.max(8, Math.round((row.totalQty / maxQty) * 100));
            const variantLine = row.variants
              .map((v) => `${v.variantName} ×${v.qty}`)
              .join('  ·  ');

            return (
              <View key={row.key} style={styles.row}>
                <View style={styles.rowTop}>
                  <View style={{ flex: 1, gap: 2 }}>
                    <Text style={styles.productName} numberOfLines={1}>
                      {row.productName}
                    </Text>
                    <Text style={styles.variantText} numberOfLines={2}>
                      {variantLine}
                    </Text>
                    <Text style={styles.metaText}>
                      {row.orderCount} {row.orderCount === 1 ? 'order' : 'orders'} ·{' '}
                      {formatMoney(row.totalSales)}
                    </Text>
                  </View>

                  <View style={styles.qtyBadge}>
                    <Text style={styles.qtyText}>×{row.totalQty}</Text>
                  </View>
                </View>

                <View style={styles.barTrack}>
                  <View style={[styles.barFill, { width: `${pct}%` }]} />
                </View>
              </View>
            );
          })}

          {hiddenCount > 0 && onOpenFull ? (
            <Pressable
              onPress={() => {
                hapticLight();
                onOpenFull();
              }}
              style={styles.moreBtn}
            >
              <Text style={styles.moreBtnText}>
                +{hiddenCount} more {hiddenCount === 1 ? 'product' : 'products'} — tap to view all
              </Text>
            </Pressable>
          ) : null}
        </View>
      )}
    </View>
  );
});

const styles = StyleSheet.create({
  card: {
    ...glassCard,
    padding: 18,
    gap: 12,
  },
  headerRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 10,
  },
  titleWrap: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    flex: 1,
  },
  iconBadge: {
    width: 34,
    height: 34,
    borderRadius: 12,
    backgroundColor: 'rgba(249, 147, 51, 0.16)',
    borderWidth: 1,
    borderColor: 'rgba(249, 147, 51, 0.42)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  title: {
    fontSize: 15,
    fontWeight: '700',
    color: theme.ink,
    letterSpacing: -0.2,
  },
  sub: {
    fontSize: 11,
    color: theme.muted,
    marginTop: 1,
  },
  fullBtn: {
    paddingVertical: 6,
    paddingHorizontal: 8,
    minHeight: 36,
    justifyContent: 'center',
  },
  fullBtnText: {
    fontSize: 12,
    fontWeight: '600',
    color: theme.accent,
  },
  filterRow: {
    flexDirection: 'row',
    gap: 8,
  },
  pill: {
    ...glassPill,
    paddingHorizontal: 14,
    paddingVertical: 8,
    minHeight: 36,
    justifyContent: 'center',
  },
  pillActive: {
    ...glassPillActive,
  },
  pillText: {
    fontSize: 12,
    fontWeight: '600',
    color: theme.muted,
  },
  pillTextActive: {
    color: '#140B08',
    fontWeight: '700',
  },
  emptyWrap: {
    alignItems: 'center',
    justifyContent: 'center',
    paddingVertical: 20,
    gap: 6,
  },
  emptyText: {
    fontSize: 13,
    color: theme.muted,
    textAlign: 'center',
  },
  list: {
    gap: 2,
  },
  row: {
    paddingVertical: 11,
    borderTopWidth: 1,
    borderTopColor: 'rgba(247, 233, 178, 0.10)',
    gap: 8,
  },
  rowTop: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
  },
  productName: {
    fontSize: 14,
    fontWeight: '700',
    color: '#FFFFFF',
    letterSpacing: -0.2,
  },
  variantText: {
    fontSize: 12,
    color: theme.accent,
    fontWeight: '500',
  },
  metaText: {
    fontSize: 11,
    color: theme.muted,
  },
  qtyBadge: {
    minWidth: 48,
    paddingHorizontal: 12,
    paddingVertical: 7,
    borderRadius: 14,
    backgroundColor: 'rgba(249, 147, 51, 0.22)',
    borderWidth: 1,
    borderColor: 'rgba(249, 147, 51, 0.55)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  qtyText: {
    fontSize: 15,
    fontWeight: '800',
    color: '#FFFDF7',
    fontVariant: ['tabular-nums'],
  },
  barTrack: {
    height: 4,
    borderRadius: 999,
    backgroundColor: 'rgba(247, 233, 178, 0.10)',
    overflow: 'hidden',
  },
  barFill: {
    height: '100%',
    borderRadius: 999,
    backgroundColor: theme.primary,
  },
  moreBtn: {
    marginTop: 6,
    paddingVertical: 10,
    alignItems: 'center',
    borderTopWidth: 1,
    borderTopColor: 'rgba(247, 233, 178, 0.10)',
  },
  moreBtnText: {
    fontSize: 12,
    fontWeight: '600',
    color: theme.accent,
  },
});
