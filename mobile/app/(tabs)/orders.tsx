import React, { useCallback, useEffect, useState } from 'react';
import {
  Alert,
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
import { buildChecklistSteps, generateUuid, localDb } from '@/db';
import { useSync } from '@/sync/SyncContext';
import { ScreenHeader } from '@/components/ScreenHeader';
import { formatMoney, nowIso, theme, todayIsoDate } from '@/theme';
import type {
  Customer,
  FulfillmentType,
  Order,
  OrderFulfillmentStep,
  OrderItem,
  Payment,
  Product,
  ProductVariant,
} from '@/types/models';

export default function OrdersScreen() {
  const { dataVersion, notifyLocalChange, triggerSync, status } = useSync();
  const [filterType, setFilterType] = useState<'all' | FulfillmentType>('all');
  const [orders, setOrders] = useState<Order[]>([]);
  const [customers, setCustomers] = useState<Customer[]>([]);
  const [products, setProducts] = useState<Product[]>([]);
  const [variants, setVariants] = useState<ProductVariant[]>([]);
  const [allSteps, setAllSteps] = useState<OrderFulfillmentStep[]>([]);
  const [allItems, setAllItems] = useState<OrderItem[]>([]);

  // Create modal
  const [createOpen, setCreateOpen] = useState(false);
  const [customerId, setCustomerId] = useState('');
  const [fulfillmentType, setFulfillmentType] = useState<FulfillmentType>('delivery');
  const [requestedDate, setRequestedDate] = useState(todayIsoDate());
  const [deliveryFee, setDeliveryFee] = useState('150');
  const [selectedVariantId, setSelectedVariantId] = useState('');
  const [qty, setQty] = useState('1');
  const [recipientPhone, setRecipientPhone] = useState('');
  const [notes, setNotes] = useState('');

  // Detail modal
  const [selectedOrder, setSelectedOrder] = useState<Order | null>(null);
  const [payAmount, setPayAmount] = useState('');

  const load = useCallback(async () => {
    const [o, c, p, v, s, i] = await Promise.all([
      localDb.list<Order>('orders'),
      localDb.list<Customer>('customers'),
      localDb.list<Product>('products'),
      localDb.list<ProductVariant>('product_variants'),
      localDb.list<OrderFulfillmentStep>('order_fulfillment_steps'),
      localDb.list<OrderItem>('order_items'),
    ]);
    setOrders(o.sort((a, b) => (b.created_at ?? b.updated_at).localeCompare(a.created_at ?? a.updated_at)));
    setCustomers(c);
    setProducts(p);
    setVariants(v);
    setAllSteps(s);
    setAllItems(i);

    if (selectedOrder) {
      const fresh = o.find((x) => x.id === selectedOrder.id) ?? null;
      setSelectedOrder(fresh);
    }
  }, [selectedOrder?.id]);

  useEffect(() => {
    load();
  }, [load, dataVersion]);

  const customerMap = new Map(customers.map((c) => [c.id, c.name]));
  const productMap = new Map(products.map((p) => [p.id, p.name]));

  const createOrder = async () => {
    const variant = variants.find((v) => v.id === selectedVariantId);
    if (!customerId || !variant) return;

    const ts = nowIso();
    const orderId = generateUuid();
    const quantity = Math.max(1, Number(qty) || 1);
    const unitPrice = Number(variant.price);
    const subtotal = Math.round(unitPrice * quantity * 100) / 100;
    const fee = fulfillmentType === 'delivery' ? Math.max(0, Number(deliveryFee) || 0) : 0;
    const total = Math.round((subtotal + fee) * 100) / 100;

    const order: Order = {
      id: orderId,
      order_reference: `ZOI-${todayIsoDate().replace(/-/g, '')}-${orderId.slice(0, 4).toUpperCase()}`,
      customer_id: customerId,
      fulfillment_type: fulfillmentType,
      requested_date: requestedDate || todayIsoDate(),
      status: 'pending',
      payment_status: 'unpaid',
      fulfillment_status: 'pending',
      subtotal_amount: subtotal,
      discount_amount: 0,
      delivery_fee: fee,
      total_amount: total,
      amount_paid: 0,
      recipient_phone: recipientPhone.trim() || null,
      special_instructions: notes.trim() || null,
      created_at: ts,
      updated_at: ts,
      deleted_at: null,
      _pending: true,
    };

    const item: OrderItem = {
      id: generateUuid(),
      order_id: orderId,
      product_id: variant.product_id,
      product_variant_id: variant.id,
      product_name_snapshot: productMap.get(variant.product_id) ?? 'Product',
      variant_name_snapshot: variant.name,
      unit_price: unitPrice,
      quantity,
      line_total: subtotal,
      created_at: ts,
      updated_at: ts,
      deleted_at: null,
      _pending: true,
    };

    const steps = buildChecklistSteps(orderId, fulfillmentType);

    await localDb.put('orders', order);
    await localDb.enqueueMutation({
      idempotency_key: generateUuid(),
      entity: 'orders',
      action: 'create',
      record_id: orderId,
      updated_at: ts,
      data: order,
    });

    await localDb.put('order_items', item);
    await localDb.enqueueMutation({
      idempotency_key: generateUuid(),
      entity: 'order_items',
      action: 'create',
      record_id: item.id,
      updated_at: ts,
      data: item,
    });

    await localDb.bulkPut('order_fulfillment_steps', steps);
    for (const step of steps) {
      await localDb.enqueueMutation({
        idempotency_key: generateUuid(),
        entity: 'order_fulfillment_steps',
        action: 'create',
        record_id: step.id,
        updated_at: ts,
        data: step,
      });
    }

    setCreateOpen(false);
    setRecipientPhone('');
    setNotes('');
    setQty('1');
    notifyLocalChange();
  };

  const toggleStep = async (order: Order, step: OrderFulfillmentStep) => {
    const targetCompleted = !step.is_completed;
    const isFinal = step.step_key === 'delivered' || step.step_key === 'picked_up';

    const execute = async () => {
      const ts = nowIso();
      const updatedStep: OrderFulfillmentStep = {
        ...step,
        is_completed: targetCompleted,
        completed_at: targetCompleted ? ts : null,
        updated_at: ts,
        _pending: true,
      };
      await localDb.put('order_fulfillment_steps', updatedStep);
      await localDb.enqueueMutation({
        idempotency_key: generateUuid(),
        entity: 'order_fulfillment_steps',
        action: 'update',
        record_id: step.id,
        updated_at: ts,
        data: updatedStep,
      });

      const orderSteps = allSteps
        .filter((s) => s.order_id === order.id)
        .map((s) => (s.id === step.id ? updatedStep : s));
      const anyDone = orderSteps.some((s) => s.is_completed);
      const finalDone = orderSteps.some(
        (s) => (s.step_key === 'delivered' || s.step_key === 'picked_up') && s.is_completed,
      );

      const nextStatus: Order['status'] = finalDone ? 'completed' : anyDone ? 'in_progress' : 'pending';
      const updatedOrder: Order = {
        ...order,
        status: nextStatus,
        completed_at: finalDone ? ts : null,
        updated_at: ts,
        _pending: true,
      };
      await localDb.put('orders', updatedOrder);
      await localDb.enqueueMutation({
        idempotency_key: generateUuid(),
        entity: 'orders',
        action: 'update',
        record_id: order.id,
        updated_at: ts,
        data: updatedOrder,
      });

      setSelectedOrder(updatedOrder);
      notifyLocalChange();
    };

    if (targetCompleted && isFinal) {
      if (Platform.OS === 'web') {
        if (window.confirm(`Mark ${order.order_reference} as Completed?`)) {
          await execute();
        }
        return;
      }
      Alert.alert(
        'Mark Order Completed?',
        `Confirm that ${order.order_reference} is ${step.label.toLowerCase()}.`,
        [
          { text: 'Not Yet', style: 'cancel' },
          { text: 'Yes, Complete', onPress: () => execute() },
        ],
      );
      return;
    }

    await execute();
  };

  const recordPayment = async (order: Order) => {
    const amt = Math.round(Number(payAmount) * 100) / 100;
    if (!amt || amt <= 0) return;

    const ts = nowIso();
    const payId = generateUuid();
    const payment: Payment = {
      id: payId,
      order_id: order.id,
      payment_type: amt >= Number(order.total_amount) - Number(order.amount_paid) ? 'payment' : 'down_payment',
      amount: amt,
      payment_method: 'cash',
      idempotency_key: payId,
      paid_at: ts,
      status: 'posted',
      created_at: ts,
      updated_at: ts,
      deleted_at: null,
      _pending: true,
    };

    const newPaid = Math.min(Number(order.total_amount), Number(order.amount_paid) + amt);
    const updatedOrder: Order = {
      ...order,
      amount_paid: newPaid,
      payment_status: newPaid >= Number(order.total_amount) ? 'fully_paid' : 'partially_paid',
      updated_at: ts,
      _pending: true,
    };

    await localDb.put('payments', payment);
    await localDb.enqueueMutation({
      idempotency_key: generateUuid(),
      entity: 'payments',
      action: 'create',
      record_id: payId,
      updated_at: ts,
      data: payment,
    });

    await localDb.put('orders', updatedOrder);
    await localDb.enqueueMutation({
      idempotency_key: generateUuid(),
      entity: 'orders',
      action: 'update',
      record_id: order.id,
      updated_at: ts,
      data: updatedOrder,
    });

    setPayAmount('');
    setSelectedOrder(updatedOrder);
    notifyLocalChange();
  };

  const visibleOrders = orders.filter(
    (o) => filterType === 'all' || o.fulfillment_type === filterType,
  );

  const selectedSteps = selectedOrder
    ? allSteps
        .filter((s) => s.order_id === selectedOrder.id)
        .sort((a, b) => a.sort_order - b.sort_order)
    : [];
  const selectedItems = selectedOrder
    ? allItems.filter((i) => i.order_id === selectedOrder.id)
    : [];

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <ScreenHeader
        title="Orders"
        subtitle="Delivery & Customer Pickup checklists"
        right={
          <Pressable
            onPress={() => {
              setCustomerId(customers[0]?.id ?? '');
              setSelectedVariantId(variants[0]?.id ?? '');
              setCreateOpen(true);
            }}
            style={styles.addBtn}
          >
            <Ionicons name="add" size={18} color="#FFFFFF" />
            <Text style={styles.addBtnText}>New</Text>
          </Pressable>
        }
      />

      {/* Method Filter Tabs */}
      <View style={styles.tabsRow}>
        {(['all', 'delivery', 'pickup'] as const).map((tab) => (
          <Pressable
            key={tab}
            onPress={() => setFilterType(tab)}
            style={[styles.tabChip, filterType === tab && styles.tabChipActive]}
          >
            <Text style={[styles.tabText, filterType === tab && styles.tabTextActive]}>
              {tab === 'all' ? 'All' : tab === 'delivery' ? 'Delivery' : 'Pickup'}
            </Text>
          </Pressable>
        ))}
      </View>

      <ScrollView
        contentContainerStyle={styles.body}
        refreshControl={<RefreshControl refreshing={status === 'syncing'} onRefresh={triggerSync} tintColor={theme.primary} />}
      >
        {visibleOrders.length === 0 ? (
          <Text style={styles.empty}>No orders yet. Tap + New to create one offline.</Text>
        ) : (
          visibleOrders.map((o) => {
            const steps = allSteps.filter((s) => s.order_id === o.id);
            const done = steps.filter((s) => s.is_completed).length;
            const pct = steps.length > 0 ? Math.round((done / steps.length) * 100) : 0;
            return (
              <Pressable key={o.id} onPress={() => setSelectedOrder(o)} style={styles.card}>
                <View style={styles.rowBetween}>
                  <View style={styles.rowGap}>
                    <Text style={styles.ref}>{o.order_reference}</Text>
                    {o._pending ? <Text style={styles.pending}>Pending</Text> : null}
                  </View>
                  <Text style={styles.total}>{formatMoney(o.total_amount)}</Text>
                </View>
                <Text style={styles.meta}>
                  {customerMap.get(o.customer_id) ?? 'Customer'} · {o.fulfillment_type === 'delivery' ? 'Delivery' : 'Pickup'} · {o.status}
                </Text>
                <View style={styles.progressTrack}>
                  <View style={[styles.progressFill, { width: `${pct}%`, backgroundColor: pct === 100 ? theme.success : theme.primary }]} />
                </View>
                <Text style={styles.progressLbl}>Checklist {pct}% ({done}/{steps.length}) · Paid {formatMoney(o.amount_paid)}</Text>
              </Pressable>
            );
          })
        )}
      </ScrollView>

      {/* Order Detail & Interactive 6-Step Checklist Modal */}
      <Modal visible={Boolean(selectedOrder)} transparent animationType="slide" onRequestClose={() => setSelectedOrder(null)}>
        <View style={styles.modalBg}>
          <ScrollView contentContainerStyle={styles.modalScroll}>
            {selectedOrder ? (
              <View style={styles.modalCard}>
                <View style={styles.rowBetween}>
                  <Text style={styles.modalTitle}>{selectedOrder.order_reference}</Text>
                  <Pressable onPress={() => setSelectedOrder(null)}>
                    <Ionicons name="close" size={24} color={theme.muted} />
                  </Pressable>
                </View>
                <Text style={styles.meta}>
                  {customerMap.get(selectedOrder.customer_id) ?? 'Customer'} · {selectedOrder.fulfillment_type.toUpperCase()} · {selectedOrder.status.toUpperCase()}
                </Text>
                {selectedOrder.recipient_phone ? (
                  <Text style={styles.meta}>Phone: {selectedOrder.recipient_phone}</Text>
                ) : null}

                {/* Items */}
                <View style={styles.sectionBox}>
                  <Text style={styles.sectionLbl}>Items</Text>
                  {selectedItems.map((item) => (
                    <Text key={item.id} style={styles.itemLine}>
                      {item.quantity}× {item.product_name_snapshot} ({item.variant_name_snapshot}) — {formatMoney(item.line_total)}
                    </Text>
                  ))}
                  <Text style={styles.balanceLine}>
                    Total: {formatMoney(selectedOrder.total_amount)} · Paid: {formatMoney(selectedOrder.amount_paid)}
                  </Text>
                </View>

                {/* Checklist */}
                <Text style={styles.sectionLbl}>
                  {selectedOrder.fulfillment_type === 'delivery' ? 'Delivery Checklist' : 'Customer Pickup Checklist'}
                </Text>
                {selectedSteps.map((step) => (
                  <Pressable
                    key={step.id}
                    onPress={() => toggleStep(selectedOrder, step)}
                    style={[styles.stepRow, step.is_completed && styles.stepRowDone]}
                  >
                    <Ionicons
                      name={step.is_completed ? 'checkbox' : 'square-outline'}
                      size={22}
                      color={step.is_completed ? theme.primary : theme.muted}
                    />
                    <Text style={[styles.stepText, step.is_completed && styles.stepTextDone]}>
                      {step.label}
                    </Text>
                  </Pressable>
                ))}

                {/* Quick Payment */}
                {Number(selectedOrder.total_amount) - Number(selectedOrder.amount_paid) > 0 ? (
                  <View style={styles.payRow}>
                    <TextInput
                      value={payAmount}
                      onChangeText={setPayAmount}
                      placeholder="Record payment (₱)"
                      keyboardType="decimal-pad"
                      placeholderTextColor={theme.muted}
                      style={[styles.input, { flex: 1 }]}
                    />
                    <Pressable onPress={() => recordPayment(selectedOrder)} style={styles.saveBtn}>
                      <Text style={styles.saveText}>Pay</Text>
                    </Pressable>
                  </View>
                ) : null}
              </View>
            ) : null}
          </ScrollView>
        </View>
      </Modal>

      {/* Create Order Modal */}
      <Modal visible={createOpen} transparent animationType="slide" onRequestClose={() => setCreateOpen(false)}>
        <View style={styles.modalBg}>
          <ScrollView contentContainerStyle={styles.modalScroll}>
            <View style={styles.modalCard}>
              <Text style={styles.modalTitle}>Create Order (Offline-Ready)</Text>

              <Text style={styles.sectionLbl}>Fulfillment Method</Text>
              <View style={styles.tabsRow}>
                {(['delivery', 'pickup'] as const).map((t) => (
                  <Pressable
                    key={t}
                    onPress={() => setFulfillmentType(t)}
                    style={[styles.tabChip, fulfillmentType === t && styles.tabChipActive]}
                  >
                    <Text style={[styles.tabText, fulfillmentType === t && styles.tabTextActive]}>
                      {t === 'delivery' ? 'Delivery' : 'Customer Pickup'}
                    </Text>
                  </Pressable>
                ))}
              </View>

              <Text style={styles.sectionLbl}>Customer</Text>
              <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 6 }}>
                {customers.map((c) => (
                  <Pressable
                    key={c.id}
                    onPress={() => setCustomerId(c.id)}
                    style={[styles.selectChip, customerId === c.id && styles.selectChipActive]}
                  >
                    <Text style={[styles.selectText, customerId === c.id && styles.selectTextActive]}>
                      {c.name}
                    </Text>
                  </Pressable>
                ))}
              </ScrollView>

              <Text style={styles.sectionLbl}>Product Variant</Text>
              <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 6 }}>
                {variants.map((v) => (
                  <Pressable
                    key={v.id}
                    onPress={() => setSelectedVariantId(v.id)}
                    style={[styles.selectChip, selectedVariantId === v.id && styles.selectChipActive]}
                  >
                    <Text style={[styles.selectText, selectedVariantId === v.id && styles.selectTextActive]}>
                      {productMap.get(v.product_id)} · {v.name} ({formatMoney(v.price)})
                    </Text>
                  </Pressable>
                ))}
              </ScrollView>

              <TextInput value={qty} onChangeText={setQty} placeholder="Quantity" keyboardType="number-pad" placeholderTextColor={theme.muted} style={styles.input} />
              <TextInput value={requestedDate} onChangeText={setRequestedDate} placeholder="YYYY-MM-DD" placeholderTextColor={theme.muted} style={styles.input} />
              {fulfillmentType === 'delivery' ? (
                <TextInput value={deliveryFee} onChangeText={setDeliveryFee} placeholder="Delivery Fee (₱)" keyboardType="decimal-pad" placeholderTextColor={theme.muted} style={styles.input} />
              ) : null}
              <TextInput value={recipientPhone} onChangeText={setRecipientPhone} placeholder="Phone Number (optional)" keyboardType="phone-pad" placeholderTextColor={theme.muted} style={styles.input} />
              <TextInput value={notes} onChangeText={setNotes} placeholder="Special instructions (optional)" placeholderTextColor={theme.muted} style={styles.input} />

              <View style={styles.modalBtns}>
                <Pressable
                  onPress={() => {
                    setCreateOpen(false);
                    setRecipientPhone('');
                  }}
                  style={styles.cancelBtn}
                >
                  <Text style={styles.cancelText}>Cancel</Text>
                </Pressable>
                <Pressable onPress={createOrder} style={styles.saveBtn}>
                  <Text style={styles.saveText}>Create Order</Text>
                </Pressable>
              </View>
            </View>
          </ScrollView>
        </View>
      </Modal>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: theme.bg },
  addBtn: { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: theme.primary, paddingHorizontal: 12, paddingVertical: 7, borderRadius: 10 },
  addBtnText: { color: '#FFFFFF', fontSize: 12, fontWeight: '700' },
  tabsRow: { flexDirection: 'row', gap: 8, paddingHorizontal: 14, paddingTop: 10 },
  tabChip: { paddingHorizontal: 14, paddingVertical: 7, borderRadius: 10, backgroundColor: theme.surface, borderWidth: 1, borderColor: theme.border },
  tabChipActive: { backgroundColor: theme.primary, borderColor: theme.primary },
  tabText: { fontSize: 12, fontWeight: '700', color: theme.muted },
  tabTextActive: { color: '#FFFFFF' },
  body: { padding: 14, gap: 10, paddingBottom: 32 },
  empty: { textAlign: 'center', color: theme.muted, marginTop: 32, fontSize: 13 },
  card: { backgroundColor: theme.surface, borderRadius: 16, padding: 14, borderWidth: 1, borderColor: theme.border, gap: 6 },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  rowGap: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  ref: { fontSize: 15, fontWeight: '800', color: theme.primary },
  pending: { fontSize: 9, fontWeight: '700', color: theme.warning, backgroundColor: theme.warningSoft, paddingHorizontal: 6, paddingVertical: 2, borderRadius: 6 },
  total: { fontSize: 15, fontWeight: '800', color: theme.ink },
  meta: { fontSize: 12, color: theme.muted },
  progressTrack: { height: 7, borderRadius: 4, backgroundColor: theme.surfaceAlt, overflow: 'hidden', marginTop: 4 },
  progressFill: { height: '100%', borderRadius: 4 },
  progressLbl: { fontSize: 11, color: theme.muted },
  modalBg: { flex: 1, backgroundColor: 'rgba(15,23,42,0.45)', justifyContent: 'center' },
  modalScroll: { padding: 16, justifyContent: 'center', flexGrow: 1 },
  modalCard: { backgroundColor: theme.surface, borderRadius: 20, padding: 20, gap: 10 },
  modalTitle: { fontSize: 18, fontWeight: '800', color: theme.ink },
  sectionBox: { backgroundColor: theme.bg, borderRadius: 12, padding: 12, gap: 4 },
  sectionLbl: { fontSize: 12, fontWeight: '700', color: theme.ink, marginTop: 4 },
  itemLine: { fontSize: 12, color: theme.ink },
  balanceLine: { fontSize: 12, fontWeight: '700', color: theme.primary, marginTop: 4 },
  stepRow: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 12, borderRadius: 12, borderWidth: 1, borderColor: theme.border, backgroundColor: theme.surface },
  stepRowDone: { backgroundColor: theme.primarySoft, borderColor: theme.primaryBorder },
  stepText: { fontSize: 13, fontWeight: '600', color: theme.ink, flex: 1 },
  stepTextDone: { color: theme.primary, textDecorationLine: 'line-through' },
  payRow: { flexDirection: 'row', gap: 8, marginTop: 6 },
  selectChip: { paddingHorizontal: 12, paddingVertical: 8, borderRadius: 10, backgroundColor: theme.bg, borderWidth: 1, borderColor: theme.border },
  selectChipActive: { backgroundColor: theme.primarySoft, borderColor: theme.primary },
  selectText: { fontSize: 12, fontWeight: '600', color: theme.muted },
  selectTextActive: { color: theme.primary },
  input: { borderWidth: 1, borderColor: theme.border, backgroundColor: theme.bg, borderRadius: 12, paddingHorizontal: 12, paddingVertical: 10, fontSize: 14, color: theme.ink },
  modalBtns: { flexDirection: 'row', justifyContent: 'flex-end', gap: 10, marginTop: 8 },
  cancelBtn: { paddingHorizontal: 16, paddingVertical: 10, borderRadius: 12, borderWidth: 1, borderColor: theme.border },
  cancelText: { fontWeight: '700', color: theme.muted },
  saveBtn: { paddingHorizontal: 20, paddingVertical: 10, borderRadius: 12, backgroundColor: theme.primary, justifyContent: 'center' },
  saveText: { fontWeight: '700', color: '#FFFFFF' },
});
