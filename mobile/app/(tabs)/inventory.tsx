import React, { useCallback, useEffect, useState } from 'react';
import {
  FlatList,
  KeyboardAvoidingView,
  Modal,
  Platform,
  Pressable,
  RefreshControl,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { SafeAreaView, useSafeAreaInsets } from 'react-native-safe-area-context';
import { Ionicons } from '@expo/vector-icons';
import { generateUuid, localDb, safeNum } from '@/db';
import { useSync } from '@/sync/SyncContext';
import { ScreenHeader } from '@/components/ScreenHeader';
import { LiquidBackdrop } from '@/components/LiquidBackdrop';
import { AppButton } from '@/components/AppButton';
import { ConfirmDialog } from '@/components/ConfirmDialog';
import { SkeletonCard } from '@/components/SkeletonCard';
import { useResponsive } from '@/utils/responsive';
import { hapticLight } from '@/utils/haptics';
import { formatMoney, glassCard, glassCardDark, glassInput, glassModal, nowIso, theme } from '@/theme';
import type { InventoryItem } from '@/types/models';

const InventoryRow = React.memo(function InventoryRow({
  item,
  onAdjust,
  onDelete,
}: {
  item: InventoryItem;
  onAdjust: (item: InventoryItem, delta: number) => void;
  onDelete: (item: InventoryItem) => void;
}) {
  const isLow = Number(item.current_stock) <= Number(item.reorder_level);
  return (
    <View style={styles.card}>
      <View style={styles.topRow}>
        <View style={{ flex: 1, minWidth: 0 }}>
          <View style={styles.rowGap}>
            <Text style={styles.name}>{item.name}</Text>
            {isLow ? <Text style={styles.lowBadge}>Low Stock</Text> : null}
            {item._pending ? <Text style={styles.pending}>Saved offline</Text> : null}
          </View>
          <Text style={styles.meta}>
            Reorder at {item.reorder_level} {item.unit} · {formatMoney(item.unit_cost)}/{item.unit}
          </Text>
        </View>
        <AppButton
          icon="trash-outline"
          variant="icon"
          iconColor={theme.danger}
          onPress={() => onDelete(item)}
          accessibilityLabel={`Delete ${item.name}`}
        />
      </View>

      <View style={styles.stockRow}>
        <Text style={[styles.stockVal, isLow && { color: theme.danger }]}>
          {item.current_stock} {item.unit}
        </Text>
        <View style={styles.adjustBtns}>
          <AppButton label="-1" variant="secondary" compact onPress={() => onAdjust(item, -1)} />
          <AppButton label="+1" compact onPress={() => onAdjust(item, 1)} />
          <AppButton label="+5" compact onPress={() => onAdjust(item, 5)} />
        </View>
      </View>
    </View>
  );
});

export default function InventoryScreen() {
  const { dataVersion, notifyLocalChange, triggerSync, status } = useSync();
  const { contentStyle } = useResponsive();
  const insets = useSafeAreaInsets();
  const [loading, setLoading] = useState(true);
  const [items, setItems] = useState<InventoryItem[]>([]);
  const [modalOpen, setModalOpen] = useState(false);
  const [saving, setSaving] = useState(false);
  const [deleteTarget, setDeleteTarget] = useState<InventoryItem | null>(null);
  const [name, setName] = useState('');
  const [unit, setUnit] = useState('pcs');
  const [stock, setStock] = useState('0');
  const [reorder, setReorder] = useState('5');
  const [cost, setCost] = useState('0');

  const load = useCallback(async () => {
    const list = await localDb.list<InventoryItem>('inventory_items');
    setItems(list.sort((a, b) => a.name.localeCompare(b.name)));
    setLoading(false);
  }, []);

  useEffect(() => {
    load();
  }, [load, dataVersion]);

  const saveNew = async () => {
    if (!name.trim() || saving) return;
    setSaving(true);
    try {
      const ts = nowIso();
      const record: InventoryItem = {
        id: generateUuid(),
        name: name.trim(),
        unit: unit.trim() || 'pcs',
        current_stock: Math.max(0, safeNum(stock)),
        reorder_level: Math.max(0, safeNum(reorder)),
        unit_cost: Math.max(0, safeNum(cost)),
        created_at: ts,
        updated_at: ts,
        deleted_at: null,
        _pending: true,
      };
      await localDb.put('inventory_items', record);
      await localDb.enqueueMutation({
        idempotency_key: generateUuid(),
        entity: 'inventory_items',
        action: 'create',
        record_id: record.id,
        updated_at: ts,
        data: record,
      });
      setName('');
      setStock('0');
      setReorder('5');
      setCost('0');
      setModalOpen(false);
      notifyLocalChange();
    } finally {
      setSaving(false);
    }
  };

  const adjust = useCallback(async (item: InventoryItem, delta: number) => {
    hapticLight();
    const ts = nowIso();
    const next = Math.max(0, Math.round((Number(item.current_stock || 0) + delta) * 1000) / 1000);
    const updated: InventoryItem = { ...item, current_stock: next, updated_at: ts, _pending: true };
    await localDb.put('inventory_items', updated);
    await localDb.enqueueMutation({
      idempotency_key: generateUuid(),
      entity: 'inventory_items',
      action: 'update',
      record_id: item.id,
      updated_at: ts,
      data: updated,
    });
    notifyLocalChange();
  }, [notifyLocalChange]);

  const confirmDelete = async () => {
    if (!deleteTarget) return;
    const ts = nowIso();
    await localDb.put('inventory_items', { ...deleteTarget, deleted_at: ts, updated_at: ts, _pending: true });
    await localDb.enqueueMutation({
      idempotency_key: generateUuid(),
      entity: 'inventory_items',
      action: 'delete',
      record_id: deleteTarget.id,
      updated_at: ts,
      data: { id: deleteTarget.id, deleted_at: ts },
    });
    setDeleteTarget(null);
    notifyLocalChange();
  };

  const renderInventoryItem = useCallback(
    ({ item }: { item: InventoryItem }) => (
      <InventoryRow item={item} onAdjust={adjust} onDelete={setDeleteTarget} />
    ),
    [adjust],
  );

  return (
    <LiquidBackdrop>
      <SafeAreaView style={styles.safe} edges={['top']}>
        <ScreenHeader
          title="Inventory"
          subtitle="Ingredients & supplies"
          right={
            <Pressable
              onPress={() => {
                hapticLight();
                setModalOpen(true);
              }}
              style={styles.addBtn}
              accessibilityRole="button"
              accessibilityLabel="Add inventory item"
            >
              <Ionicons name="add" size={18} color="#FFFFFF" />
              <Text style={styles.addBtnText}>Add</Text>
            </Pressable>
          }
        />

        <FlatList
          data={items}
          keyExtractor={(item) => item.id}
          initialNumToRender={12}
          maxToRenderPerBatch={10}
          windowSize={5}
          removeClippedSubviews={Platform.OS !== 'web'}
          contentContainerStyle={[styles.body, contentStyle, { paddingBottom: Math.max(108, insets.bottom + 98) }]}
          refreshControl={
            <RefreshControl refreshing={status === 'syncing'} onRefresh={triggerSync} tintColor={theme.primary} />
          }
          ListEmptyComponent={
            loading ? (
              <SkeletonCard count={4} />
            ) : (
              <Text style={styles.empty}>No inventory items yet. Tap + Add to track ingredients.</Text>
            )
          }
          renderItem={renderInventoryItem}
        />

        <Modal visible={modalOpen} transparent animationType="slide" onRequestClose={() => setModalOpen(false)}>
          <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.modalBg}>
            <View style={styles.modalCard}>
              <Text style={styles.modalTitle}>New Inventory Item</Text>
              <TextInput value={name} onChangeText={setName} placeholder="Item Name (e.g. Unsalted Butter)" placeholderTextColor={theme.muted} style={styles.input} />
              <TextInput value={unit} onChangeText={setUnit} placeholder="Unit (kg, pcs, blocks, L)" placeholderTextColor={theme.muted} style={styles.input} />
              <TextInput value={stock} onChangeText={setStock} placeholder="Current Stock" keyboardType="decimal-pad" placeholderTextColor={theme.muted} style={styles.input} />
              <TextInput value={reorder} onChangeText={setReorder} placeholder="Low Stock Alert Level" keyboardType="decimal-pad" placeholderTextColor={theme.muted} style={styles.input} />
              <TextInput value={cost} onChangeText={setCost} placeholder="Unit Cost (₱)" keyboardType="decimal-pad" placeholderTextColor={theme.muted} style={styles.input} />
              <View style={styles.modalBtns}>
                <AppButton label="Cancel" variant="outline" onPress={() => setModalOpen(false)} disabled={saving} />
                <AppButton label="Save Item" loading={saving} onPress={saveNew} />
              </View>
            </View>
          </KeyboardAvoidingView>
        </Modal>

        <ConfirmDialog
          visible={Boolean(deleteTarget)}
          title="Delete Inventory Item?"
          message={`Are you sure you want to delete "${deleteTarget?.name ?? ''}"?`}
          confirmLabel="Delete"
          destructive
          onConfirm={confirmDelete}
          onCancel={() => setDeleteTarget(null)}
        />
      </SafeAreaView>
    </LiquidBackdrop>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: 'transparent' },
  addBtn: { ...glassCardDark, flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 14, paddingVertical: 10, minHeight: 44 },
  addBtnText: { color: '#FFFFFF', fontSize: 12, fontWeight: '600' },
  body: { padding: 16, gap: 12, paddingBottom: 108 },
  empty: { textAlign: 'center', color: theme.muted, marginTop: 32, fontSize: 13 },
  card: { ...glassCard, padding: 16, gap: 10, marginBottom: 10 },
  topRow: { flexDirection: 'row', alignItems: 'flex-start' },
  rowGap: { flexDirection: 'row', alignItems: 'center', flexWrap: 'wrap', gap: 6 },
  name: { fontSize: 15, fontWeight: '700', color: theme.ink, letterSpacing: -0.2 },
  lowBadge: { fontSize: 10, fontWeight: '700', color: theme.danger, backgroundColor: theme.dangerSoft, paddingHorizontal: 8, paddingVertical: 2, borderRadius: 999 },
  pending: { fontSize: 9, fontWeight: '700', color: theme.warning, backgroundColor: theme.warningSoft, paddingHorizontal: 7, paddingVertical: 2, borderRadius: 999 },
  meta: { fontSize: 12, color: theme.muted, marginTop: 2 },
  stockRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  stockVal: { fontSize: 19, fontWeight: '700', color: theme.ink, letterSpacing: -0.3 },
  adjustBtns: { flexDirection: 'row', gap: 6 },
  modalBg: { flex: 1, backgroundColor: 'rgba(0, 0, 0, 0.45)', justifyContent: 'center', padding: 18 },
  modalCard: { ...glassModal, padding: 22, gap: 10 },
  modalTitle: { fontSize: 19, fontWeight: '700', color: theme.ink, letterSpacing: -0.3, marginBottom: 4 },
  input: { ...glassInput, paddingHorizontal: 14, paddingVertical: 11, fontSize: 14, color: theme.ink },
  modalBtns: { flexDirection: 'row', justifyContent: 'flex-end', gap: 10, marginTop: 8 },
});
