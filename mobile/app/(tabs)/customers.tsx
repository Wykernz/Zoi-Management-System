import React, { useCallback, useDeferredValue, useEffect, useMemo, useState } from 'react';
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
import { generateUuid, localDb } from '@/db';
import { useSync } from '@/sync/SyncContext';
import { ScreenHeader } from '@/components/ScreenHeader';
import { LiquidBackdrop } from '@/components/LiquidBackdrop';
import { AppButton } from '@/components/AppButton';
import { ConfirmDialog } from '@/components/ConfirmDialog';
import { SkeletonCard } from '@/components/SkeletonCard';
import { useResponsive } from '@/utils/responsive';
import { hapticLight } from '@/utils/haptics';
import { glassCard, glassCardDark, glassInput, glassModal, nowIso, theme } from '@/theme';
import type { Customer } from '@/types/models';

const CustomerRow = React.memo(function CustomerRow({
  customer: c,
  onEdit,
  onDelete,
}: {
  customer: Customer;
  onEdit: (c: Customer) => void;
  onDelete: (c: Customer) => void;
}) {
  const metaText = [c.phone, c.email].filter(Boolean).join(' · ');
  return (
    <View style={styles.card}>
      <View style={{ flex: 1, minWidth: 0 }}>
        <View style={styles.rowGap}>
          <Text style={styles.name}>{c.name}</Text>
          {c._pending ? <Text style={styles.pending}>Saved offline</Text> : null}
        </View>
        {metaText ? <Text style={styles.meta}>{metaText}</Text> : null}
        {c.address ? <Text style={styles.addr}>{c.address}</Text> : null}
      </View>
      <View style={styles.actions}>
        <AppButton icon="create-outline" variant="icon" onPress={() => onEdit(c)} accessibilityLabel={`Edit ${c.name}`} />
        <AppButton icon="trash-outline" variant="icon" iconColor={theme.danger} onPress={() => onDelete(c)} accessibilityLabel={`Delete ${c.name}`} />
      </View>
    </View>
  );
});

export default function CustomersScreen() {
  const { dataVersion, notifyLocalChange, triggerSync, status } = useSync();
  const { contentStyle } = useResponsive();
  const insets = useSafeAreaInsets();
  const [loading, setLoading] = useState(true);
  const [customers, setCustomers] = useState<Customer[]>([]);
  const [search, setSearch] = useState('');
  const [modalOpen, setModalOpen] = useState(false);
  const [saving, setSaving] = useState(false);
  const [editing, setEditing] = useState<Customer | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<Customer | null>(null);
  const [name, setName] = useState('');
  const [phone, setPhone] = useState('');
  const [email, setEmail] = useState('');
  const [address, setAddress] = useState('');
  const [notes, setNotes] = useState('');

  const load = useCallback(async () => {
    const list = await localDb.list<Customer>('customers');
    setCustomers(list.sort((a, b) => a.name.localeCompare(b.name)));
    setLoading(false);
  }, []);

  useEffect(() => {
    load();
  }, [load, dataVersion]);

  const openCreate = useCallback(() => {
    hapticLight();
    setEditing(null);
    setName('');
    setPhone('');
    setEmail('');
    setAddress('');
    setNotes('');
    setModalOpen(true);
  }, []);

  const openEdit = useCallback((c: Customer) => {
    hapticLight();
    setEditing(c);
    setName(c.name);
    setPhone(c.phone ?? '');
    setEmail(c.email ?? '');
    setAddress(c.address ?? '');
    setNotes(c.notes ?? '');
    setModalOpen(true);
  }, []);

  const save = async () => {
    if (!name.trim() || saving) return;
    setSaving(true);
    try {
      const ts = nowIso();
      const record: Customer = {
        id: editing?.id ?? generateUuid(),
        name: name.trim(),
        phone: phone.trim() || null,
        email: email.trim() || null,
        address: address.trim() || null,
        notes: notes.trim() || null,
        created_at: editing?.created_at ?? ts,
        updated_at: ts,
        deleted_at: null,
        _pending: true,
      };
      await localDb.put('customers', record);
      await localDb.enqueueMutation({
        idempotency_key: generateUuid(),
        entity: 'customers',
        action: editing ? 'update' : 'create',
        record_id: record.id,
        updated_at: ts,
        data: record,
      });
      setModalOpen(false);
      notifyLocalChange();
    } finally {
      setSaving(false);
    }
  };

  const confirmDelete = async () => {
    if (!deleteTarget) return;
    const ts = nowIso();
    await localDb.put('customers', { ...deleteTarget, deleted_at: ts, updated_at: ts, _pending: true });
    await localDb.enqueueMutation({
      idempotency_key: generateUuid(),
      entity: 'customers',
      action: 'delete',
      record_id: deleteTarget.id,
      updated_at: ts,
      data: { id: deleteTarget.id, deleted_at: ts },
    });
    setDeleteTarget(null);
    notifyLocalChange();
  };

  const deferredSearch = useDeferredValue(search);
  const filtered = useMemo(() => {
    const q = deferredSearch.toLowerCase();
    return customers.filter(
      (c) =>
        c.name.toLowerCase().includes(q) ||
        (c.phone ?? '').toLowerCase().includes(q),
    );
  }, [customers, deferredSearch]);

  const renderCustomer = useCallback(
    ({ item: c }: { item: Customer }) => (
      <CustomerRow customer={c} onEdit={openEdit} onDelete={setDeleteTarget} />
    ),
    [openEdit],
  );

  return (
    <LiquidBackdrop>
      <SafeAreaView style={styles.safe} edges={['top']}>
        <ScreenHeader
          title="Customers"
          subtitle={`${customers.length} saved`}
          right={
            <Pressable onPress={openCreate} style={styles.addBtn} accessibilityRole="button" accessibilityLabel="Add customer">
              <Ionicons name="add" size={18} color="#FFFFFF" />
              <Text style={styles.addBtnText}>Add</Text>
            </Pressable>
          }
        />

        <View style={[styles.searchWrap, contentStyle]}>
          <TextInput
            value={search}
            onChangeText={setSearch}
            placeholder="Search customer name or phone..."
            placeholderTextColor={theme.muted}
            style={styles.searchInput}
          />
        </View>

        <FlatList
          data={filtered}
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
              <Text style={styles.empty}>No customers yet. Tap + Add to register one offline.</Text>
            )
          }
          renderItem={renderCustomer}
        />

        <Modal visible={modalOpen} transparent animationType="slide" onRequestClose={() => setModalOpen(false)}>
          <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.modalBg}>
            <View style={styles.modalCard}>
              <Text style={styles.modalTitle}>{editing ? 'Edit Customer' : 'New Customer'}</Text>
              <TextInput value={name} onChangeText={setName} placeholder="Full Name *" placeholderTextColor={theme.muted} style={styles.input} />
              <TextInput value={phone} onChangeText={setPhone} placeholder="Phone Number (optional)" keyboardType="phone-pad" placeholderTextColor={theme.muted} style={styles.input} />
              <TextInput value={email} onChangeText={setEmail} placeholder="Email (optional)" keyboardType="email-address" placeholderTextColor={theme.muted} style={styles.input} />
              <TextInput value={address} onChangeText={setAddress} placeholder="Delivery Address (optional)" placeholderTextColor={theme.muted} style={styles.input} />
              <TextInput value={notes} onChangeText={setNotes} placeholder="Notes (optional)" placeholderTextColor={theme.muted} style={styles.input} />
              <View style={styles.modalBtns}>
                <AppButton label="Cancel" variant="outline" onPress={() => setModalOpen(false)} disabled={saving} />
                <AppButton label="Save" loading={saving} onPress={save} />
              </View>
            </View>
          </KeyboardAvoidingView>
        </Modal>

        <ConfirmDialog
          visible={Boolean(deleteTarget)}
          title="Delete Customer?"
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
  searchWrap: { paddingHorizontal: 16, paddingTop: 6, paddingBottom: 4 },
  searchInput: { ...glassCard, borderRadius: 999, paddingHorizontal: 16, paddingVertical: 11, fontSize: 14, color: theme.ink },
  body: { padding: 16, gap: 12, paddingBottom: 108 },
  empty: { textAlign: 'center', color: theme.muted, marginTop: 32, fontSize: 13 },
  card: { ...glassCard, flexDirection: 'row', alignItems: 'center', padding: 16, marginBottom: 10 },
  rowGap: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  name: { fontSize: 15, fontWeight: '700', color: theme.ink, letterSpacing: -0.2 },
  pending: { fontSize: 9, fontWeight: '700', color: theme.warning, backgroundColor: theme.warningSoft, paddingHorizontal: 7, paddingVertical: 2, borderRadius: 999 },
  meta: { fontSize: 12, color: theme.muted, marginTop: 2 },
  addr: { fontSize: 11, color: theme.muted, marginTop: 2 },
  actions: { flexDirection: 'row', gap: 6 },
  modalBg: { flex: 1, backgroundColor: 'rgba(0, 0, 0, 0.45)', justifyContent: 'center', padding: 18 },
  modalCard: { ...glassModal, padding: 22, gap: 10 },
  modalTitle: { fontSize: 19, fontWeight: '700', color: theme.ink, letterSpacing: -0.3, marginBottom: 4 },
  input: { ...glassInput, paddingHorizontal: 14, paddingVertical: 11, fontSize: 14, color: theme.ink },
  modalBtns: { flexDirection: 'row', justifyContent: 'flex-end', gap: 10, marginTop: 8 },
});
