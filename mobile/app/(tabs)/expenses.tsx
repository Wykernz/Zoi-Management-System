import React, { useCallback, useEffect, useMemo, useState } from 'react';
import {
  FlatList,
  Image,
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
import { toManilaDateKey } from '@/utils/datetime';
import { useSync } from '@/sync/SyncContext';
import { ScreenHeader } from '@/components/ScreenHeader';
import { LiquidBackdrop } from '@/components/LiquidBackdrop';
import { AppButton } from '@/components/AppButton';
import { ConfirmDialog } from '@/components/ConfirmDialog';
import { SkeletonCard } from '@/components/SkeletonCard';
import { useResponsive } from '@/utils/responsive';
import { hapticLight } from '@/utils/haptics';
import { captureImageFromCamera, pickImageFromGallery } from '@/utils/imageHelper';
import {
  formatManilaDate,
  formatMoney,
  glassCard,
  glassCardDark,
  glassInput,
  glassModal,
  glassPill,
  glassPillActive,
  nowIso,
  theme,
  todayIsoDate,
} from '@/theme';
import type { Expense } from '@/types/models';

const CATEGORIES = ['ingredients', 'packaging', 'utilities', 'delivery', 'other'];

const ExpenseRow = React.memo(function ExpenseRow({
  expense: e,
  onDelete,
}: {
  expense: Expense;
  onDelete: (e: Expense) => void;
}) {
  const imgSrc = e.local_receipt_uri || e.receipt_url;
  return (
    <View style={styles.card}>
      {imgSrc ? <Image source={{ uri: imgSrc }} style={styles.thumb} /> : null}
      <View style={{ flex: 1, minWidth: 0 }}>
        <View style={styles.rowGap}>
          <Text style={styles.name}>{e.description}</Text>
          {e._pending ? <Text style={styles.pending}>Saved offline</Text> : null}
        </View>
        <Text style={styles.meta}>
          {e.category.toUpperCase()} · {formatManilaDate(e.expense_date)}
        </Text>
      </View>
      <View style={styles.rightCol}>
        <Text style={styles.amount}>{formatMoney(e.amount)}</Text>
        <AppButton
          icon="trash-outline"
          variant="icon"
          iconColor={theme.danger}
          onPress={() => onDelete(e)}
          accessibilityLabel={`Delete ${e.description}`}
        />
      </View>
    </View>
  );
});

export default function ExpensesScreen() {
  const { dataVersion, notifyLocalChange, triggerSync, status } = useSync();
  const { contentStyle } = useResponsive();
  const insets = useSafeAreaInsets();
  const [loading, setLoading] = useState(true);
  const [expenses, setExpenses] = useState<Expense[]>([]);
  const [modalOpen, setModalOpen] = useState(false);
  const [saving, setSaving] = useState(false);
  const [deleteTarget, setDeleteTarget] = useState<Expense | null>(null);
  const [category, setCategory] = useState('ingredients');
  const [description, setDescription] = useState('');
  const [amount, setAmount] = useState('');
  const [expenseDate, setExpenseDate] = useState(todayIsoDate());
  const [pickedUri, setPickedUri] = useState<string | null>(null);
  const [pickedMime, setPickedMime] = useState('image/jpeg');
  const [pickedBlob, setPickedBlob] = useState<Blob | null>(null);
  const [pickedFileName, setPickedFileName] = useState('receipt.jpg');

  const load = useCallback(async () => {
    const list = await localDb.list<Expense>('expenses');
    setExpenses(list.sort((a, b) => (b.expense_date ?? '').localeCompare(a.expense_date ?? '')));
    setLoading(false);
  }, []);

  useEffect(() => {
    load();
  }, [load, dataVersion]);

  const handleGallery = async () => {
    const res = await pickImageFromGallery('receipt');
    if (res) {
      setPickedUri(res.uri);
      setPickedMime(res.mimeType);
      setPickedBlob(res.blob);
      setPickedFileName(res.fileName);
    }
  };

  const handleCamera = async () => {
    const res = await captureImageFromCamera('receipt');
    if (res) {
      setPickedUri(res.uri);
      setPickedMime(res.mimeType);
      setPickedBlob(res.blob);
      setPickedFileName(res.fileName);
    }
  };

  const save = async () => {
    const parsedAmt = safeNum(amount);
    if (!description.trim() || parsedAmt <= 0 || saving) return;
    setSaving(true);
    try {
      const ts = nowIso();
      const id = generateUuid();
      const record: Expense = {
        id,
        category,
        description: description.trim(),
        amount: Math.round(parsedAmt * 100) / 100,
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
        await localDb.enqueueUpload({
          id: generateUuid(),
          entity: 'expenses',
          record_id: id,
          field: 'receipt_url',
          folder: 'expenses',
          file_name: pickedFileName,
          mime_type: pickedMime,
          blob: pickedBlob,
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
      setPickedBlob(null);
      setModalOpen(false);
      notifyLocalChange();
    } finally {
      setSaving(false);
    }
  };

  const confirmDelete = async () => {
    if (!deleteTarget) return;
    const ts = nowIso();
    await localDb.put('expenses', { ...deleteTarget, deleted_at: ts, updated_at: ts, _pending: true });
    await localDb.enqueueMutation({
      idempotency_key: generateUuid(),
      entity: 'expenses',
      action: 'delete',
      record_id: deleteTarget.id,
      updated_at: ts,
      data: { id: deleteTarget.id, deleted_at: ts },
    });
    setDeleteTarget(null);
    notifyLocalChange();
  };

  const monthTotal = useMemo(() => {
    const monthPrefix = todayIsoDate().slice(0, 7);
    return expenses
      .filter((e) => toManilaDateKey(e.expense_date).slice(0, 7) === monthPrefix)
      .reduce((sum, e) => sum + safeNum(e.amount), 0);
  }, [expenses]);

  const renderExpense = useCallback(
    ({ item: e }: { item: Expense }) => (
      <ExpenseRow expense={e} onDelete={setDeleteTarget} />
    ),
    [],
  );

  return (
    <LiquidBackdrop>
      <SafeAreaView style={styles.safe} edges={['top']}>
        <ScreenHeader
          title="Expenses"
          subtitle={`This month: ${formatMoney(monthTotal)}`}
          right={
            <Pressable
              onPress={() => {
                hapticLight();
                setModalOpen(true);
              }}
              style={styles.addBtn}
              accessibilityRole="button"
              accessibilityLabel="Log expense"
            >
              <Ionicons name="add" size={18} color="#FFFFFF" />
              <Text style={styles.addBtnText}>Add</Text>
            </Pressable>
          }
        />

        <FlatList
          data={expenses}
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
              <Text style={styles.empty}>No expenses logged yet. Tap + Add to record one offline.</Text>
            )
          }
          renderItem={renderExpense}
        />

        <Modal visible={modalOpen} transparent animationType="slide" onRequestClose={() => setModalOpen(false)}>
          <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.modalBg}>
            <View style={styles.modalCard}>
              <Text style={styles.modalTitle}>Log Expense</Text>
              <View style={styles.catRow}>
                {CATEGORIES.map((cat) => (
                  <Pressable
                    key={cat}
                    onPress={() => {
                      hapticLight();
                      setCategory(cat);
                    }}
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
              <TextInput value={expenseDate} onChangeText={setExpenseDate} placeholder="YYYY-MM-DD (Asia/Manila)" placeholderTextColor={theme.muted} style={styles.input} />

              {pickedUri ? (
                <Image source={{ uri: pickedUri }} style={styles.previewImg} />
              ) : null}

              <View style={{ flexDirection: 'row', gap: 8 }}>
                <View style={{ flex: 1, minWidth: 0 }}>
                  <AppButton label="Gallery" variant="outline" icon="images-outline" compact fullWidth onPress={handleGallery} />
                </View>
                <View style={{ flex: 1, minWidth: 0 }}>
                  <AppButton label="Camera" variant="outline" icon="camera-outline" compact fullWidth onPress={handleCamera} />
                </View>
              </View>

              <View style={styles.modalBtns}>
                <AppButton label="Cancel" variant="outline" onPress={() => setModalOpen(false)} disabled={saving} />
                <AppButton label="Save" loading={saving} onPress={save} />
              </View>
            </View>
          </KeyboardAvoidingView>
        </Modal>

        <ConfirmDialog
          visible={Boolean(deleteTarget)}
          title="Delete Expense?"
          message={`Are you sure you want to delete "${deleteTarget?.description ?? ''}"?`}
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
  card: { ...glassCard, flexDirection: 'row', alignItems: 'center', gap: 12, padding: 16, marginBottom: 10 },
  thumb: { width: 48, height: 48, borderRadius: 12, backgroundColor: theme.surfaceAlt },
  rowGap: { flexDirection: 'row', alignItems: 'center', flexWrap: 'wrap', gap: 6 },
  name: { fontSize: 14, fontWeight: '700', color: theme.ink, letterSpacing: -0.2 },
  pending: { fontSize: 9, fontWeight: '700', color: theme.warning, backgroundColor: theme.warningSoft, paddingHorizontal: 7, paddingVertical: 2, borderRadius: 999 },
  meta: { fontSize: 11, color: theme.muted, marginTop: 2 },
  rightCol: { alignItems: 'flex-end', gap: 6 },
  amount: { fontSize: 15, fontWeight: '700', color: theme.danger },
  modalBg: { flex: 1, backgroundColor: 'rgba(0, 0, 0, 0.45)', justifyContent: 'center', padding: 18 },
  modalCard: { ...glassModal, padding: 22, gap: 10 },
  modalTitle: { fontSize: 19, fontWeight: '700', color: theme.ink, letterSpacing: -0.3, marginBottom: 4 },
  catRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  catChip: { ...glassPill, paddingHorizontal: 12, paddingVertical: 6 },
  catChipActive: { ...glassPillActive },
  catText: { fontSize: 11, fontWeight: '600', color: theme.muted, textTransform: 'capitalize' },
  catTextActive: { color: '#FFFFFF' },
  input: { ...glassInput, paddingHorizontal: 14, paddingVertical: 11, fontSize: 14, color: theme.ink },
  previewImg: { width: '100%', height: 120, borderRadius: 14, backgroundColor: theme.surfaceAlt },
  modalBtns: { flexDirection: 'row', justifyContent: 'flex-end', gap: 10, marginTop: 8 },
});
