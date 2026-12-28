import React, { useCallback, useEffect, useState } from 'react';
import {
  Image,
  Modal,
  Platform,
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
import * as ImagePicker from 'expo-image-picker';
import { generateUuid, localDb } from '@/db';
import { useSync } from '@/sync/SyncContext';
import { ScreenHeader } from '@/components/ScreenHeader';
import { formatMoney, nowIso, theme, todayIsoDate } from '@/theme';
import type { Expense } from '@/types/models';

const CATEGORIES = ['ingredients', 'packaging', 'utilities', 'delivery', 'other'];

export default function ExpensesScreen() {
  const { dataVersion, notifyLocalChange, triggerSync, status } = useSync();
  const [expenses, setExpenses] = useState<Expense[]>([]);
  const [modalOpen, setModalOpen] = useState(false);
  const [category, setCategory] = useState('ingredients');
  const [description, setDescription] = useState('');
  const [amount, setAmount] = useState('');
  const [expenseDate, setExpenseDate] = useState(todayIsoDate());
  const [pickedUri, setPickedUri] = useState<string | null>(null);
  const [pickedMime, setPickedMime] = useState('image/jpeg');

  const load = useCallback(async () => {
    const list = await localDb.list<Expense>('expenses');
    setExpenses(list.sort((a, b) => (b.expense_date ?? '').localeCompare(a.expense_date ?? '')));
  }, []);

  useEffect(() => {
    load();
  }, [load, dataVersion]);

  const pickReceipt = async () => {
    const result = await ImagePicker.launchImageLibraryAsync({
      mediaTypes: ['images'],
      quality: 0.75,
    });
    if (!result.canceled && result.assets[0]) {
      setPickedUri(result.assets[0].uri);
      setPickedMime(result.assets[0].mimeType || 'image/jpeg');
    }
  };

  const save = async () => {
    if (!description.trim() || !Number(amount)) return;
    const ts = nowIso();
    const id = generateUuid();
    const record: Expense = {
      id,
      category,
      description: description.trim(),
      amount: Math.round(Number(amount) * 100) / 100,
      expense_date: expenseDate || todayIsoDate(),
      payment_method: 'cash',
      receipt_url: null,
      local_receipt_uri: pickedUri,
      created_at: ts,
      updated_at: ts,
      deleted_at: null,
      _pending: true,
    };

    await localDb.put('expenses', record);

    if (pickedUri) {
      let blob: Blob | null = null;
      if (Platform.OS === 'web') {
        try {
          blob = await (await fetch(pickedUri)).blob();
        } catch {
          blob = null;
        }
      }
      await localDb.enqueueUpload({
        id: generateUuid(),
        entity: 'expenses',
        record_id: id,
        field: 'receipt_url',
        folder: 'expenses',
        file_name: `receipt-${Date.now()}.jpg`,
        mime_type: pickedMime,
        blob,
        local_uri: pickedUri,
      });
    }

    await localDb.enqueueMutation({
      idempotency_key: generateUuid(),
      entity: 'expenses',
      action: 'create',
      record_id: id,
      updated_at: ts,
      data: record,
    });

    setDescription('');
    setAmount('');
    setPickedUri(null);
    setModalOpen(false);
    notifyLocalChange();
  };

  const softDelete = async (e: Expense) => {
    const ts = nowIso();
    await localDb.put('expenses', { ...e, deleted_at: ts, updated_at: ts, _pending: true });
    await localDb.enqueueMutation({
      idempotency_key: generateUuid(),
      entity: 'expenses',
      action: 'delete',
      record_id: e.id,
      updated_at: ts,
      data: { id: e.id, deleted_at: ts },
    });
    notifyLocalChange();
  };

  const monthPrefix = todayIsoDate().slice(0, 7);
  const monthTotal = expenses
    .filter((e) => (e.expense_date ?? '').slice(0, 7) === monthPrefix)
    .reduce((sum, e) => sum + Number(e.amount || 0), 0);

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <ScreenHeader
        title="Expenses"
        subtitle={`This month: ${formatMoney(monthTotal)}`}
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
        {expenses.length === 0 ? (
          <Text style={styles.empty}>No expenses logged yet. Tap + Add to record one offline.</Text>
        ) : (
          expenses.map((e) => {
            const imgSrc = e.receipt_url || e.local_receipt_uri;
            return (
              <View key={e.id} style={styles.card}>
                {imgSrc ? <Image source={{ uri: imgSrc }} style={styles.thumb} /> : null}
                <View style={{ flex: 1 }}>
                  <View style={styles.rowGap}>
                    <Text style={styles.name}>{e.description}</Text>
                    {e._pending ? <Text style={styles.pending}>Pending</Text> : null}
                  </View>
                  <Text style={styles.meta}>
                    {e.category.toUpperCase()} · {e.expense_date}
                  </Text>
                </View>
                <View style={styles.rightCol}>
                  <Text style={styles.amount}>{formatMoney(e.amount)}</Text>
                  <Pressable onPress={() => softDelete(e)}>
                    <Ionicons name="trash-outline" size={16} color={theme.danger} />
                  </Pressable>
                </View>
              </View>
            );
          })
        )}
      </ScrollView>

      <Modal visible={modalOpen} transparent animationType="slide" onRequestClose={() => setModalOpen(false)}>
        <View style={styles.modalBg}>
          <View style={styles.modalCard}>
            <Text style={styles.modalTitle}>Log Expense</Text>
            <View style={styles.catRow}>
              {CATEGORIES.map((cat) => (
                <Pressable
                  key={cat}
                  onPress={() => setCategory(cat)}
                  style={[styles.catChip, category === cat && styles.catChipActive]}
                >
                  <Text style={[styles.catText, category === cat && styles.catTextActive]}>
                    {cat}
                  </Text>
                </Pressable>
              ))}
            </View>
            <TextInput value={description} onChangeText={setDescription} placeholder="Description (e.g. Sugar & Eggs) *" placeholderTextColor={theme.muted} style={styles.input} />
            <TextInput value={amount} onChangeText={setAmount} placeholder="Amount (₱) *" keyboardType="decimal-pad" placeholderTextColor={theme.muted} style={styles.input} />
            <TextInput value={expenseDate} onChangeText={setExpenseDate} placeholder="YYYY-MM-DD" placeholderTextColor={theme.muted} style={styles.input} />

            <Pressable onPress={pickReceipt} style={styles.uploadBtn}>
              <Ionicons name="camera-outline" size={18} color={theme.primary} />
              <Text style={styles.uploadText}>
                {pickedUri ? 'Receipt attached (queued offline)' : 'Attach Receipt Photo (optional)'}
              </Text>
            </Pressable>

            <View style={styles.modalBtns}>
              <Pressable onPress={() => setModalOpen(false)} style={styles.cancelBtn}>
                <Text style={styles.cancelText}>Cancel</Text>
              </Pressable>
              <Pressable onPress={save} style={styles.saveBtn}>
                <Text style={styles.saveText}>Save</Text>
              </Pressable>
            </View>
          </View>
        </View>
      </Modal>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: theme.bg },
  addBtn: { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: theme.primary, paddingHorizontal: 12, paddingVertical: 7, borderRadius: 10 },
  addBtnText: { color: '#FFFFFF', fontSize: 12, fontWeight: '700' },
  body: { padding: 14, gap: 10, paddingBottom: 32 },
  empty: { textAlign: 'center', color: theme.muted, marginTop: 32, fontSize: 13 },
  card: { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: theme.surface, borderRadius: 16, padding: 14, borderWidth: 1, borderColor: theme.border },
  thumb: { width: 44, height: 44, borderRadius: 10, backgroundColor: theme.surfaceAlt },
  rowGap: { flexDirection: 'row', alignItems: 'center', flexWrap: 'wrap', gap: 6 },
  name: { fontSize: 14, fontWeight: '700', color: theme.ink },
  pending: { fontSize: 9, fontWeight: '700', color: theme.warning, backgroundColor: theme.warningSoft, paddingHorizontal: 6, paddingVertical: 2, borderRadius: 6 },
  meta: { fontSize: 11, color: theme.muted, marginTop: 2 },
  rightCol: { alignItems: 'flex-end', gap: 6 },
  amount: { fontSize: 14, fontWeight: '800', color: theme.danger },
  modalBg: { flex: 1, backgroundColor: 'rgba(15,23,42,0.45)', justifyContent: 'center', padding: 18 },
  modalCard: { backgroundColor: theme.surface, borderRadius: 20, padding: 20, gap: 10 },
  modalTitle: { fontSize: 18, fontWeight: '800', color: theme.ink, marginBottom: 4 },
  catRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  catChip: { paddingHorizontal: 10, paddingVertical: 6, borderRadius: 8, backgroundColor: theme.bg, borderWidth: 1, borderColor: theme.border },
  catChipActive: { backgroundColor: theme.primarySoft, borderColor: theme.primary },
  catText: { fontSize: 11, fontWeight: '600', color: theme.muted, textTransform: 'capitalize' },
  catTextActive: { color: theme.primary },
  input: { borderWidth: 1, borderColor: theme.border, backgroundColor: theme.bg, borderRadius: 12, paddingHorizontal: 12, paddingVertical: 10, fontSize: 14, color: theme.ink },
  uploadBtn: { flexDirection: 'row', alignItems: 'center', gap: 8, padding: 12, borderRadius: 12, borderWidth: 1, borderStyle: 'dashed', borderColor: theme.primary, backgroundColor: theme.primarySoft },
  uploadText: { fontSize: 12, fontWeight: '700', color: theme.primary },
  modalBtns: { flexDirection: 'row', justifyContent: 'flex-end', gap: 10, marginTop: 8 },
  cancelBtn: { paddingHorizontal: 16, paddingVertical: 10, borderRadius: 12, borderWidth: 1, borderColor: theme.border },
  cancelText: { fontWeight: '700', color: theme.muted },
  saveBtn: { paddingHorizontal: 20, paddingVertical: 10, borderRadius: 12, backgroundColor: theme.primary },
  saveText: { fontWeight: '700', color: '#FFFFFF' },
});
