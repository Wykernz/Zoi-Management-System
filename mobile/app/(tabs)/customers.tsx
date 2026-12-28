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
import { nowIso, theme } from '@/theme';
import type { Customer } from '@/types/models';

export default function CustomersScreen() {
  const { dataVersion, notifyLocalChange, triggerSync, status } = useSync();
  const [customers, setCustomers] = useState<Customer[]>([]);
  const [search, setSearch] = useState('');
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<Customer | null>(null);
  const [name, setName] = useState('');
  const [phone, setPhone] = useState('');
  const [email, setEmail] = useState('');
  const [address, setAddress] = useState('');
  const [notes, setNotes] = useState('');

  const load = useCallback(async () => {
    const list = await localDb.list<Customer>('customers');
    setCustomers(list.sort((a, b) => a.name.localeCompare(b.name)));
  }, []);

  useEffect(() => {
    load();
  }, [load, dataVersion]);

  const openCreate = () => {
    setEditing(null);
    setName('');
    setPhone('');
    setEmail('');
    setAddress('');
    setNotes('');
    setModalOpen(true);
  };

  const openEdit = (c: Customer) => {
    setEditing(c);
    setName(c.name);
    setPhone(c.phone ?? '');
    setEmail(c.email ?? '');
    setAddress(c.address ?? '');
    setNotes(c.notes ?? '');
    setModalOpen(true);
  };

  const save = async () => {
    if (!name.trim()) return;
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
  };

  const softDelete = async (c: Customer) => {
    const ts = nowIso();
    await localDb.put('customers', { ...c, deleted_at: ts, updated_at: ts, _pending: true });
    await localDb.enqueueMutation({
      idempotency_key: generateUuid(),
      entity: 'customers',
      action: 'delete',
      record_id: c.id,
      updated_at: ts,
      data: { id: c.id, deleted_at: ts },
    });
    notifyLocalChange();
  };

  const filtered = customers.filter(
    (c) =>
      c.name.toLowerCase().includes(search.toLowerCase()) ||
      (c.phone ?? '').toLowerCase().includes(search.toLowerCase()),
  );

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <ScreenHeader
        title="Customers"
        subtitle={`${customers.length} saved`}
        right={
          <Pressable onPress={openCreate} style={styles.addBtn}>
            <Ionicons name="add" size={18} color="#FFFFFF" />
            <Text style={styles.addBtnText}>Add</Text>
          </Pressable>
        }
      />

      <View style={styles.searchWrap}>
        <TextInput
          value={search}
          onChangeText={setSearch}
          placeholder="Search customer name or phone..."
          placeholderTextColor={theme.muted}
          style={styles.searchInput}
        />
      </View>

      <ScrollView
        contentContainerStyle={styles.body}
        refreshControl={<RefreshControl refreshing={status === 'syncing'} onRefresh={triggerSync} tintColor={theme.primary} />}
      >
        {filtered.length === 0 ? (
          <Text style={styles.empty}>No customers yet. Tap + Add to register one offline.</Text>
        ) : (
          filtered.map((c) => (
            <View key={c.id} style={styles.card}>
              <View style={{ flex: 1 }}>
                <View style={styles.rowGap}>
                  <Text style={styles.name}>{c.name}</Text>
                  {c._pending ? <Text style={styles.pending}>Pending</Text> : null}
                </View>
                {(() => {
                  const metaText = [c.phone, c.email].filter(Boolean).join(' · ');
                  return metaText ? <Text style={styles.meta}>{metaText}</Text> : null;
                })()}
                {c.address ? <Text style={styles.addr}>{c.address}</Text> : null}
              </View>
              <View style={styles.actions}>
                <Pressable onPress={() => openEdit(c)} style={styles.iconBtn}>
                  <Ionicons name="create-outline" size={18} color={theme.primary} />
                </Pressable>
                <Pressable onPress={() => softDelete(c)} style={styles.iconBtn}>
                  <Ionicons name="trash-outline" size={18} color={theme.danger} />
                </Pressable>
              </View>
            </View>
          ))
        )}
      </ScrollView>

      <Modal visible={modalOpen} transparent animationType="slide" onRequestClose={() => setModalOpen(false)}>
        <View style={styles.modalBg}>
          <View style={styles.modalCard}>
            <Text style={styles.modalTitle}>{editing ? 'Edit Customer' : 'New Customer'}</Text>
            <TextInput value={name} onChangeText={setName} placeholder="Full Name *" placeholderTextColor={theme.muted} style={styles.input} />
            <TextInput value={phone} onChangeText={setPhone} placeholder="Phone Number (optional)" keyboardType="phone-pad" placeholderTextColor={theme.muted} style={styles.input} />
            <TextInput value={email} onChangeText={setEmail} placeholder="Email (optional)" keyboardType="email-address" placeholderTextColor={theme.muted} style={styles.input} />
            <TextInput value={address} onChangeText={setAddress} placeholder="Delivery Address (optional)" placeholderTextColor={theme.muted} style={styles.input} />
            <TextInput value={notes} onChangeText={setNotes} placeholder="Notes (optional)" placeholderTextColor={theme.muted} style={styles.input} />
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
  searchWrap: { padding: 14, paddingBottom: 4 },
  searchInput: { backgroundColor: theme.surface, borderWidth: 1, borderColor: theme.border, borderRadius: 12, paddingHorizontal: 12, paddingVertical: 10, fontSize: 14, color: theme.ink },
  body: { padding: 14, gap: 10, paddingBottom: 32 },
  empty: { textAlign: 'center', color: theme.muted, marginTop: 32, fontSize: 13 },
  card: { flexDirection: 'row', alignItems: 'center', backgroundColor: theme.surface, borderRadius: 16, padding: 14, borderWidth: 1, borderColor: theme.border },
  rowGap: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  name: { fontSize: 15, fontWeight: '700', color: theme.ink },
  pending: { fontSize: 9, fontWeight: '700', color: theme.warning, backgroundColor: theme.warningSoft, paddingHorizontal: 6, paddingVertical: 2, borderRadius: 6 },
  meta: { fontSize: 12, color: theme.muted, marginTop: 2 },
  addr: { fontSize: 11, color: theme.muted, marginTop: 2 },
  actions: { flexDirection: 'row', gap: 6 },
  iconBtn: { padding: 8, borderRadius: 10, backgroundColor: theme.bg },
  modalBg: { flex: 1, backgroundColor: 'rgba(15,23,42,0.45)', justifyContent: 'center', padding: 18 },
  modalCard: { backgroundColor: theme.surface, borderRadius: 20, padding: 20, gap: 10 },
  modalTitle: { fontSize: 18, fontWeight: '800', color: theme.ink, marginBottom: 4 },
  input: { borderWidth: 1, borderColor: theme.border, backgroundColor: theme.bg, borderRadius: 12, paddingHorizontal: 12, paddingVertical: 10, fontSize: 14, color: theme.ink },
  modalBtns: { flexDirection: 'row', justifyContent: 'flex-end', gap: 10, marginTop: 8 },
  cancelBtn: { paddingHorizontal: 16, paddingVertical: 10, borderRadius: 12, borderWidth: 1, borderColor: theme.border },
  cancelText: { fontWeight: '700', color: theme.muted },
  saveBtn: { paddingHorizontal: 20, paddingVertical: 10, borderRadius: 12, backgroundColor: theme.primary },
  saveText: { fontWeight: '700', color: '#FFFFFF' },
});
