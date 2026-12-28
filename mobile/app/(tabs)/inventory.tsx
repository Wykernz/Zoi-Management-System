import React, { useCallback, useEffect, useState } from 'react';
import {
  Modal,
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
import { generateUuid, localDb } from '@/db';
import { useSync } from '@/sync/SyncContext';
import { ScreenHeader } from '@/components/ScreenHeader';
import { LiquidBackdrop } from '@/components/LiquidBackdrop';
import { formatMoney, glassCard, glassCardDark, glassInput, glassModal, nowIso, theme } from '@/theme';
import type { InventoryItem } from '@/types/models';

export default function InventoryScreen() {
  const { dataVersion, notifyLocalChange, triggerSync, status } = useSync();
  const [items, setItems] = useState<InventoryItem[]>([]);
  const [modalOpen, setModalOpen] = useState(false);
  const [name, setName] = useState('');
  const [unit, setUnit] = useState('pcs');
  const [stock, setStock] = useState('0');
  const [reorder, setReorder] = useState('5');
  const [cost, setCost] = useState('0');

  const load = useCallback(async () => {
    const list = await localDb.list<InventoryItem>('inventory_items');
    setItems(list.sort((a, b) => a.name.localeCompare(b.name)));
  }, []);

  useEffect(() => {
    load();
  }, [load, dataVersion]);

  const saveNew = async () => {
    if (!name.trim()) return;
    const ts = nowIso();
    const record: InventoryItem = {
      id: generateUuid(),
      name: name.trim(),
      unit: unit.trim() || 'pcs',
      current_stock: Number(stock) || 0,
      reorder_level: Number(reorder) || 0,
      unit_cost: Number(cost) || 0,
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
    setModalOpen(false);
    notifyLocalChange();
  };

  const adjust = async (item: InventoryItem, delta: number) => {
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
  };

  const softDelete = async (item: InventoryItem) => {
    const ts = nowIso();
    await localDb.put('inventory_items', { ...item, deleted_at: ts, updated_at: ts, _pending: true });
    await localDb.enqueueMutation({
      idempotency_key: generateUuid(),
      entity: 'inventory_items',
      action: 'delete',
      record_id: item.id,
      updated_at: ts,
      data: { id: item.id, deleted_at: ts },
    });
    notifyLocalChange();
  };

  return (
    <LiquidBackdrop>
      <SafeAreaView style={styles.safe} edges={['top']}>
      <ScreenHeader
        title="Inventory"
        subtitle="Ingredients & supplies"
        right={
          <Pressable onPress={() => setModalOpen(true)} style={styles.addBtn}>
            <Ionicons name="add" size={18} color="#FFFFFF" />
            <Text style={styles.addBtnText}>Add</Text>
          </Pressable>
        }
      />

      <ScrollView
        contentContainerStyle={styles.body}
        refreshControl={<RefreshControl refreshing={status === 'syncing'} onRefresh={triggerSync} tintColor={theme.primary} />}
      >
        {items.length === 0 ? (
          <Text style={styles.empty}>No inventory items yet. Tap + Add to track ingredients.</Text>
        ) : (
          items.map((item) => {
            const isLow = Number(item.current_stock) <= Number(item.reorder_level);
            return (
              <View key={item.id} style={styles.card}>
                <View style={styles.topRow}>
                  <View style={{ flex: 1 }}>
                    <View style={styles.rowGap}>
                      <Text style={styles.name}>{item.name}</Text>
                      {isLow ? <Text style={styles.lowBadge}>Low Stock</Text> : null}
                      {item._pending ? <Text style={styles.pending}>Pending</Text> : null}
                    </View>
                    <Text style={styles.meta}>
                      Reorder at {item.reorder_level} {item.unit} · {formatMoney(item.unit_cost)}/{item.unit}
                    </Text>
                  </View>
                  <Pressable onPress={() => softDelete(item)} style={styles.trash}>
                    <Ionicons name="trash-outline" size={16} color={theme.danger} />
                  </Pressable>
                </View>

                <View style={styles.stockRow}>
                  <Text style={[styles.stockVal, isLow && { color: theme.danger }]}>
                    {item.current_stock} {item.unit}
                  </Text>
                  <View style={styles.adjustBtns}>
                    <Pressable onPress={() => adjust(item, -1)} style={styles.adjBtn}>
                      <Text style={styles.adjText}>-1</Text>
                    </Pressable>
                    <Pressable onPress={() => adjust(item, 1)} style={styles.adjBtnPrimary}>
                      <Text style={styles.adjTextPrimary}>+1</Text>
                    </Pressable>
                    <Pressable onPress={() => adjust(item, 5)} style={styles.adjBtnPrimary}>
                      <Text style={styles.adjTextPrimary}>+5</Text>
                    </Pressable>
                  </View>
                </View>
              </View>
            );
          })
        )}
      </ScrollView>

      <Modal visible={modalOpen} transparent animationType="slide" onRequestClose={() => setModalOpen(false)}>
        <View style={styles.modalBg}>
          <View style={styles.modalCard}>
            <Text style={styles.modalTitle}>New Inventory Item</Text>
            <TextInput value={name} onChangeText={setName} placeholder="Item Name (e.g. Unsalted Butter)" placeholderTextColor={theme.muted} style={styles.input} />
            <TextInput value={unit} onChangeText={setUnit} placeholder="Unit (kg, pcs, blocks, L)" placeholderTextColor={theme.muted} style={styles.input} />
            <TextInput value={stock} onChangeText={setStock} placeholder="Current Stock" keyboardType="decimal-pad" placeholderTextColor={theme.muted} style={styles.input} />
            <TextInput value={reorder} onChangeText={setReorder} placeholder="Low Stock Alert Level" keyboardType="decimal-pad" placeholderTextColor={theme.muted} style={styles.input} />
            <TextInput value={cost} onChangeText={setCost} placeholder="Unit Cost (₱)" keyboardType="decimal-pad" placeholderTextColor={theme.muted} style={styles.input} />
            <View style={styles.modalBtns}>
              <Pressable onPress={() => setModalOpen(false)} style={styles.cancelBtn}>
                <Text style={styles.cancelText}>Cancel</Text>
              </Pressable>
              <Pressable onPress={saveNew} style={styles.saveBtn}>
                <Text style={styles.saveText}>Save Item</Text>
              </Pressable>
            </View>
          </View>
        </View>
      </Modal>
      </SafeAreaView>
    </LiquidBackdrop>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: 'transparent' },
  addBtn: { ...glassCardDark, flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 13, paddingVertical: 7 },
  addBtnText: { color: '#FFFFFF', fontSize: 12, fontWeight: '600' },
  body: { padding: 16, gap: 12, paddingBottom: 104 },
  empty: { textAlign: 'center', color: theme.muted, marginTop: 32, fontSize: 13 },
  card: { ...glassCard, padding: 16, gap: 10 },
  topRow: { flexDirection: 'row', alignItems: 'flex-start' },
  rowGap: { flexDirection: 'row', alignItems: 'center', flexWrap: 'wrap', gap: 6 },
  name: { fontSize: 15, fontWeight: '700', color: theme.ink, letterSpacing: -0.2 },
  lowBadge: { fontSize: 10, fontWeight: '700', color: theme.danger, backgroundColor: theme.dangerSoft, paddingHorizontal: 8, paddingVertical: 2, borderRadius: 999 },
  pending: { fontSize: 9, fontWeight: '700', color: theme.warning, backgroundColor: theme.warningSoft, paddingHorizontal: 7, paddingVertical: 2, borderRadius: 999 },
  meta: { fontSize: 12, color: theme.muted, marginTop: 2 },
  trash: { padding: 8, borderRadius: 999, backgroundColor: 'rgba(15, 23, 42, 0.06)' },
  stockRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  stockVal: { fontSize: 19, fontWeight: '700', color: theme.ink, letterSpacing: -0.3 },
  adjustBtns: { flexDirection: 'row', gap: 8 },
  adjBtn: { backgroundColor: 'rgba(15, 23, 42, 0.07)', paddingHorizontal: 13, paddingVertical: 7, borderRadius: 999 },
  adjText: { fontWeight: '600', color: theme.ink, fontSize: 13 },
  adjBtnPrimary: { backgroundColor: theme.primary, paddingHorizontal: 13, paddingVertical: 7, borderRadius: 999 },
  adjTextPrimary: { fontWeight: '600', color: '#FFFFFF', fontSize: 13 },
  modalBg: { flex: 1, backgroundColor: 'rgba(0, 0, 0, 0.42)', justifyContent: 'center', padding: 18 },
  modalCard: { ...glassModal, padding: 22, gap: 10 },
  modalTitle: { fontSize: 19, fontWeight: '700', color: theme.ink, letterSpacing: -0.3, marginBottom: 4 },
  input: { ...glassInput, paddingHorizontal: 14, paddingVertical: 11, fontSize: 14, color: theme.ink },
  modalBtns: { flexDirection: 'row', justifyContent: 'flex-end', gap: 10, marginTop: 8 },
  cancelBtn: { paddingHorizontal: 16, paddingVertical: 10, borderRadius: 999, borderWidth: 1, borderColor: 'rgba(15, 23, 42, 0.12)', backgroundColor: 'rgba(255, 255, 255, 0.65)' },
  cancelText: { fontWeight: '600', color: theme.muted },
  saveBtn: { paddingHorizontal: 20, paddingVertical: 10, borderRadius: 999, backgroundColor: theme.primary },
  saveText: { fontWeight: '600', color: '#FFFFFF' },
});
