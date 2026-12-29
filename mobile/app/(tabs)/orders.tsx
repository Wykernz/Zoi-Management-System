import React, { useCallback, useDeferredValue, useEffect, useMemo, useState } from 'react';
import {
  FlatList,
  Image,
  KeyboardAvoidingView,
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
import { LiquidBackdrop } from '@/components/LiquidBackdrop';
import { AppButton } from '@/components/AppButton';
import { ConfirmDialog } from '@/components/ConfirmDialog';
import { SkeletonCard } from '@/components/SkeletonCard';
import { useResponsive } from '@/utils/responsive';
import {
  formatManilaDate,
  formatManilaDateTime,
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
import {
  PRODUCT_CATEGORIES,
  type Customer,
  type FulfillmentType,
  type Order,
  type OrderFulfillmentStep,
  type OrderItem,
  type Payment,
  type Product,
  type ProductVariant,
} from '@/types/models';

export default function OrdersScreen() {
  const { dataVersion, notifyLocalChange, triggerSync, status } = useSync();
  const { contentStyle } = useResponsive();
  const [loading, setLoading] = useState(true);
  const [filterType, setFilterType] = useState<'all' | FulfillmentType>('all');
  const [orders, setOrders] = useState<Order[]>([]);
  const [customers, setCustomers] = useState<Customer[]>([]);
  const [products, setProducts] = useState<Product[]>([]);
  const [variants, setVariants] = useState<ProductVariant[]>([]);
  const [allSteps, setAllSteps] = useState<OrderFulfillmentStep[]>([]);
  const [allItems, setAllItems] = useState<OrderItem[]>([]);

  // Create order modal
  const [createOpen, setCreateOpen] = useState(false);
  const [creating, setCreating] = useState(false);
  const [customerId, setCustomerId] = useState('');
  const [customerNameInput, setCustomerNameInput] = useState('');
  const [fulfillmentType, setFulfillmentType] = useState<FulfillmentType>('delivery');
  const [requestedDate, setRequestedDate] = useState(todayIsoDate());
  const [recipientPhone, setRecipientPhone] = useState('');
  const [notes, setNotes] = useState('');
  // Selected variant quantities map (supports choosing one OR multiple products in one place!)
  const [selectedQtyMap, setSelectedQtyMap] = useState<Record<string, number>>({});

  // All-in-One Product Picker modal
  const [pickerOpen, setPickerOpen] = useState(false);
  const [pickerSearch, setPickerSearch] = useState('');
  const [pickerCategory, setPickerCategory] = useState<string>('All');

  // Detail & Edit modals
  const [selectedOrder, setSelectedOrder] = useState<Order | null>(null);
  const [payAmount, setPayAmount] = useState('');
  const [editOrderOpen, setEditOrderOpen] = useState(false);
  const [savingEdit, setSavingEdit] = useState(false);
  const [editType, setEditType] = useState<FulfillmentType>('delivery');
  const [editDate, setEditDate] = useState(todayIsoDate());
  const [editPhone, setEditPhone] = useState('');
  const [editNotes, setEditNotes] = useState('');

  // Confirmation dialogs
  const [completeConfirm, setCompleteConfirm] = useState<{
    order: Order;
    step: OrderFulfillmentStep;
  } | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<Order | null>(null);
  const [lastCreatedLabel, setLastCreatedLabel] = useState<string | null>(null);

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
    setLoading(false);

    if (selectedOrder) {
      const fresh = o.find((x) => x.id === selectedOrder.id) ?? null;
      setSelectedOrder(fresh);
    }
  }, [selectedOrder?.id]);

  useEffect(() => {
    load();
  }, [load, dataVersion]);

  const customerMap = useMemo(() => new Map(customers.map((c) => [c.id, c.name])), [customers]);
  const productMap = useMemo(() => new Map(products.map((p) => [p.id, p])), [products]);
  const variantMap = useMemo(() => new Map(variants.map((v) => [v.id, v])), [variants]);
  const deferredPickerSearch = useDeferredValue(pickerSearch);

  const stepsByOrderMap = useMemo(() => {
    const map = new Map<string, OrderFulfillmentStep[]>();
    for (const s of allSteps) {
      const list = map.get(s.order_id);
      if (list) list.push(s);
      else map.set(s.order_id, [s]);
    }
    return map;
  }, [allSteps]);

  const variantsByProductMap = useMemo(() => {
    const map = new Map<string, ProductVariant[]>();
    for (const v of variants) {
      const list = map.get(v.product_id);
      if (list) list.push(v);
      else map.set(v.product_id, [v]);
    }
    for (const list of map.values()) {
      list.sort((a, b) => a.sort_order - b.sort_order);
    }
    return map;
  }, [variants]);

  const orderLabelMap = useMemo(() => {
    const chronological = [...orders].sort((a, b) =>
      (a.created_at ?? a.updated_at).localeCompare(b.created_at ?? b.updated_at),
    );
    const map = new Map<string, string>();
    chronological.forEach((o, idx) => {
      if (/^Order\s+\d+$/i.test(o.order_reference)) {
        map.set(o.id, o.order_reference);
      } else {
        map.set(o.id, `Order ${idx + 1}`);
      }
    });
    return map;
  }, [orders]);

  const getOrderLabel = (order: Order | null | undefined): string => {
    if (!order) return '';
    return orderLabelMap.get(order.id) ?? order.order_reference;
  };

  const selectedEntries = useMemo(() => {
    return Object.entries(selectedQtyMap)
      .filter(([, q]) => q > 0)
      .map(([variantId, q]) => {
        const variant = variantMap.get(variantId);
        if (!variant) return null;
        const product = productMap.get(variant.product_id);
        return { variant, product, quantity: q, lineTotal: Math.round(Number(variant.price) * q * 100) / 100 };
      })
      .filter((x): x is NonNullable<typeof x> => Boolean(x));
  }, [selectedQtyMap, variantMap, productMap]);

  const selectedSubtotal = useMemo(
    () => selectedEntries.reduce((sum, e) => sum + e.lineTotal, 0),
    [selectedEntries],
  );
  const selectedItemCount = useMemo(
    () => selectedEntries.reduce((sum, e) => sum + e.quantity, 0),
    [selectedEntries],
  );
  const createTotal = selectedSubtotal;

  const pickerProducts = useMemo(() => {
    const q = deferredPickerSearch.trim().toLowerCase();
    return products
      .filter((p) => {
        if (pickerCategory !== 'All' && (p.category || 'Other') !== pickerCategory) return false;
        const pVars = variantsByProductMap.get(p.id) ?? [];
        if (pVars.length === 0) return false;
        if (!q) return true;
        return (
          p.name.toLowerCase().includes(q) ||
          (p.category ?? '').toLowerCase().includes(q) ||
          pVars.some((v) => v.name.toLowerCase().includes(q))
        );
      })
      .sort((a, b) => a.name.localeCompare(b.name))
      .map((p) => ({
        product: p,
        variants: variantsByProductMap.get(p.id) ?? [],
      }));
  }, [products, variantsByProductMap, deferredPickerSearch, pickerCategory]);

  const bumpQty = (variantId: string, delta: number) => {
    setSelectedQtyMap((prev) => {
      const next = Math.max(0, (prev[variantId] ?? 0) + delta);
      if (next === 0) {
        const copy = { ...prev };
        delete copy[variantId];
        return copy;
      }
      return { ...prev, [variantId]: next };
    });
  };

  const resetCreate = () => {
    setCustomerId('');
    setCustomerNameInput('');
    setSelectedQtyMap({});
    setRecipientPhone('');
    setNotes('');
    setRequestedDate(todayIsoDate());
    setCreateOpen(false);
  };

  const handleCustomerNameChange = (val: string) => {
    setCustomerNameInput(val);
    const trimmed = val.trim().toLowerCase();
    const match = customers.find((c) => c.name.trim().toLowerCase() === trimmed);
    setCustomerId(match?.id ?? '');
  };

  const filteredCustomerChips = useMemo(() => {
    const q = customerNameInput.trim().toLowerCase();
    if (!q) return customers;
    return customers.filter((c) => c.name.toLowerCase().includes(q));
  }, [customers, customerNameInput]);

  const createOrder = async (addAnother = false) => {
    const trimmedName = customerNameInput.trim();
    if (!trimmedName || selectedEntries.length === 0 || creating) return;

    setCreating(true);
    try {
      const ts = nowIso();

      // Reuse matching existing customer or create a new local customer automatically
      let resolvedCustomerId = customerId;
      if (!resolvedCustomerId) {
        const existingMatch = customers.find(
          (c) => c.name.trim().toLowerCase() === trimmedName.toLowerCase(),
        );
        if (existingMatch) {
          resolvedCustomerId = existingMatch.id;
        } else {
          const newCustomer: Customer = {
            id: generateUuid(),
            name: trimmedName,
            phone: recipientPhone.trim() || null,
            email: null,
            address: null,
            notes: null,
            created_at: ts,
            updated_at: ts,
            deleted_at: null,
            _pending: true,
          };
          await localDb.put('customers', newCustomer);
          await localDb.enqueueMutation({
            idempotency_key: generateUuid(),
            entity: 'customers',
            action: 'create',
            record_id: newCustomer.id,
            updated_at: ts,
            data: newCustomer,
          });
          resolvedCustomerId = newCustomer.id;
        }
      }

      const orderId = generateUuid();
      const total = Math.round(selectedSubtotal * 100) / 100;
      let maxOrderNum = orders.length;
      for (const existing of orders) {
        const match = existing.order_reference.match(/^Order\s+(\d+)$/i);
        if (match) {
          maxOrderNum = Math.max(maxOrderNum, Number(match[1]));
        }
      }

      const order: Order = {
        id: orderId,
        order_reference: `Order ${maxOrderNum + 1}`,
        customer_id: resolvedCustomerId,
        fulfillment_type: fulfillmentType,
        requested_date: requestedDate || todayIsoDate(),
        status: 'pending',
        payment_status: 'unpaid',
        fulfillment_status: 'pending',
        subtotal_amount: selectedSubtotal,
        discount_amount: 0,
        delivery_fee: 0,
        total_amount: total,
        amount_paid: 0,
        recipient_phone: recipientPhone.trim() || null,
        special_instructions: notes.trim() || null,
        created_at: ts,
        updated_at: ts,
        deleted_at: null,
        _pending: true,
      };

      await localDb.put('orders', order);
      await localDb.enqueueMutation({
        idempotency_key: generateUuid(),
        entity: 'orders',
        action: 'create',
        record_id: orderId,
        updated_at: ts,
        data: order,
      });

      for (const entry of selectedEntries) {
        const item: OrderItem = {
          id: generateUuid(),
          order_id: orderId,
          product_id: entry.variant.product_id,
          product_variant_id: entry.variant.id,
          product_name_snapshot: entry.product?.name ?? 'Product',
          variant_name_snapshot: entry.variant.name,
          unit_price: Number(entry.variant.price),
          quantity: entry.quantity,
          line_total: entry.lineTotal,
          created_at: ts,
          updated_at: ts,
          deleted_at: null,
          _pending: true,
        };
        await localDb.put('order_items', item);
        await localDb.enqueueMutation({
          idempotency_key: generateUuid(),
          entity: 'order_items',
          action: 'create',
          record_id: item.id,
          updated_at: ts,
          data: item,
        });
      }

      const steps = buildChecklistSteps(orderId, fulfillmentType);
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

      const createdLabel = order.order_reference;
      setLastCreatedLabel(createdLabel);
      setCustomerId('');
      setCustomerNameInput('');
      setSelectedQtyMap({});
      setRecipientPhone('');
      setNotes('');
      setRequestedDate(todayIsoDate());
      if (!addAnother) {
        setCreateOpen(false);
      }
      notifyLocalChange();
    } finally {
      setCreating(false);
    }
  };

  const openEditOrder = (order: Order) => {
    setEditType(order.fulfillment_type);
    setEditDate(order.requested_date);
    setEditPhone(order.recipient_phone ?? '');
    setEditNotes(order.special_instructions ?? '');
    setEditOrderOpen(true);
  };

  const saveEditOrder = async () => {
    if (!selectedOrder || savingEdit) return;
    setSavingEdit(true);
    try {
      const ts = nowIso();
      const subtotal = Number(selectedOrder.subtotal_amount || 0);
      const discount = Number(selectedOrder.discount_amount || 0);
      const total = Math.max(0, Math.round((subtotal - discount) * 100) / 100);

      const updated: Order = {
        ...selectedOrder,
        fulfillment_type: editType,
        requested_date: editDate || selectedOrder.requested_date,
        delivery_fee: 0,
        total_amount: total,
        recipient_phone: editPhone.trim() || null,
        special_instructions: editNotes.trim() || null,
        updated_at: ts,
        _pending: true,
      };

      await localDb.put('orders', updated);
      await localDb.enqueueMutation({
        idempotency_key: generateUuid(),
        entity: 'orders',
        action: 'update',
        record_id: updated.id,
        updated_at: ts,
        data: updated,
      });

      setSelectedOrder(updated);
      setEditOrderOpen(false);
      notifyLocalChange();
    } finally {
      setSavingEdit(false);
    }
  };

  const executeToggleStep = async (order: Order, step: OrderFulfillmentStep) => {
    const targetCompleted = !step.is_completed;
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
    setCompleteConfirm(null);
    notifyLocalChange();
  };

  const toggleStep = async (order: Order, step: OrderFulfillmentStep) => {
    const targetCompleted = !step.is_completed;
    const isFinal = step.step_key === 'delivered' || step.step_key === 'picked_up';
    if (targetCompleted && isFinal) {
      setCompleteConfirm({ order, step });
      return;
    }
    await executeToggleStep(order, step);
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

  const confirmDeleteOrder = async () => {
    if (!deleteTarget) return;
    const ts = nowIso();
    await localDb.put('orders', { ...deleteTarget, deleted_at: ts, updated_at: ts, _pending: true });
    await localDb.enqueueMutation({
      idempotency_key: generateUuid(),
      entity: 'orders',
      action: 'delete',
      record_id: deleteTarget.id,
      updated_at: ts,
      data: { id: deleteTarget.id, deleted_at: ts },
    });
    setDeleteTarget(null);
    setSelectedOrder(null);
    notifyLocalChange();
  };

  const visibleOrders = useMemo(
    () => orders.filter((o) => filterType === 'all' || o.fulfillment_type === filterType),
    [orders, filterType],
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
    <LiquidBackdrop>
      <SafeAreaView style={styles.safe} edges={['top']}>
        <ScreenHeader
          title="Orders"
          subtitle="Delivery & Customer Pickup checklists"
          right={
            <Pressable
              onPress={() => {
                setCustomerId('');
                setCustomerNameInput('');
                setSelectedQtyMap({});
                setCreateOpen(true);
              }}
              style={styles.addBtn}
              accessibilityRole="button"
              accessibilityLabel="New order"
            >
              <Ionicons name="add" size={18} color="#FFFFFF" />
              <Text style={styles.addBtnText}>New</Text>
            </Pressable>
          }
        />

        {/* Method Filter Tabs */}
        {lastCreatedLabel ? (
          <View style={styles.successWrap}>
            <View style={styles.successBanner}>
              <View style={{ flex: 1 }}>
                <Text style={styles.successTitle}>Created {lastCreatedLabel}</Text>
                <Text style={styles.successSub}>Saved locally and ready for the next order.</Text>
              </View>
              <AppButton
                label="+ Add New"
                compact
                onPress={() => {
                  setLastCreatedLabel(null);
                  setCustomerId('');
                  setCustomerNameInput('');
                  setSelectedQtyMap({});
                  setCreateOpen(true);
                }}
              />
              <AppButton
                icon="close"
                variant="icon"
                onPress={() => setLastCreatedLabel(null)}
                accessibilityLabel="Dismiss created banner"
              />
            </View>
          </View>
        ) : null}

        <View style={[styles.tabsRow, contentStyle]}>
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

        <FlatList
          data={visibleOrders}
          keyExtractor={(item) => item.id}
          initialNumToRender={10}
          maxToRenderPerBatch={8}
          windowSize={5}
          removeClippedSubviews={Platform.OS !== 'web'}
          contentContainerStyle={[styles.body, contentStyle]}
          refreshControl={
            <RefreshControl
              refreshing={status === 'syncing'}
              onRefresh={triggerSync}
              tintColor={theme.primary}
            />
          }
          ListEmptyComponent={
            loading ? (
              <SkeletonCard count={4} />
            ) : (
              <Text style={styles.empty}>No orders yet. Tap + New to create one offline.</Text>
            )
          }
          renderItem={({ item: o }) => {
            const steps = stepsByOrderMap.get(o.id) ?? [];
            const done = steps.filter((s) => s.is_completed).length;
            const pct = steps.length > 0 ? Math.round((done / steps.length) * 100) : 0;
            return (
              <Pressable onPress={() => setSelectedOrder(o)} style={styles.card}>
                <View style={styles.rowBetween}>
                  <View style={styles.rowGap}>
                    <Text style={styles.ref}>{getOrderLabel(o)}</Text>
                    {o._pending ? <Text style={styles.pending}>Pending</Text> : null}
                  </View>
                  <Text style={styles.total}>{formatMoney(o.total_amount)}</Text>
                </View>
                <Text style={styles.meta}>
                  {customerMap.get(o.customer_id) ?? 'Customer'} · {o.fulfillment_type === 'delivery' ? 'Delivery' : 'Pickup'} · {formatManilaDate(o.requested_date)}
                </Text>
                <View style={styles.progressTrack}>
                  <View
                    style={[
                      styles.progressFill,
                      { width: `${pct}%`, backgroundColor: pct === 100 ? theme.success : theme.primary },
                    ]}
                  />
                </View>
                <Text style={styles.progressLbl}>
                  Checklist {pct}% ({done}/{steps.length}) · Paid {formatMoney(o.amount_paid)} · {o.status}
                </Text>
              </Pressable>
            );
          }}
        />

        {/* Order Detail & Interactive 6-Step Checklist Modal */}
        <Modal
          visible={Boolean(selectedOrder)}
          transparent
          animationType="slide"
          onRequestClose={() => setSelectedOrder(null)}
        >
          <KeyboardAvoidingView
            behavior={Platform.OS === 'ios' ? 'padding' : undefined}
            style={styles.modalBg}
          >
            <ScrollView contentContainerStyle={styles.modalScroll} keyboardShouldPersistTaps="handled">
              {selectedOrder ? (
                <View style={styles.modalCard}>
                  <View style={styles.rowBetween}>
                    <Text style={styles.modalTitle}>{getOrderLabel(selectedOrder)}</Text>
                    <View style={styles.rowGap}>
                      <AppButton
                        icon="create-outline"
                        variant="icon"
                        onPress={() => openEditOrder(selectedOrder)}
                        accessibilityLabel="Edit order"
                      />
                      <AppButton
                        icon="trash-outline"
                        variant="icon"
                        iconColor={theme.danger}
                        onPress={() => setDeleteTarget(selectedOrder)}
                        accessibilityLabel="Delete order"
                      />
                      <AppButton
                        icon="close"
                        variant="icon"
                        onPress={() => setSelectedOrder(null)}
                        accessibilityLabel="Close order details"
                      />
                    </View>
                  </View>
                  <Text style={styles.meta}>
                    {customerMap.get(selectedOrder.customer_id) ?? 'Customer'} · {selectedOrder.fulfillment_type.toUpperCase()} · {selectedOrder.status.toUpperCase()}
                  </Text>
                  <Text style={styles.meta}>
                    Requested: {formatManilaDate(selectedOrder.requested_date)}
                    {selectedOrder.recipient_phone ? ` · Phone: ${selectedOrder.recipient_phone}` : ''}
                  </Text>
                  <Text style={styles.timestampMeta}>
                    Created: {formatManilaDateTime(selectedOrder.created_at)} · Updated: {formatManilaDateTime(selectedOrder.updated_at)}
                  </Text>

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
                      <AppButton label="Pay" onPress={() => recordPayment(selectedOrder)} />
                    </View>
                  ) : null}
                </View>
              ) : null}
            </ScrollView>
          </KeyboardAvoidingView>
        </Modal>

        {/* Edit Order Modal */}
        <Modal
          visible={editOrderOpen}
          transparent
          animationType="fade"
          onRequestClose={() => setEditOrderOpen(false)}
        >
          <KeyboardAvoidingView
            behavior={Platform.OS === 'ios' ? 'padding' : undefined}
            style={styles.modalBg}
          >
            <ScrollView contentContainerStyle={styles.modalScroll} keyboardShouldPersistTaps="handled">
              <View style={styles.modalCard}>
                <Text style={styles.modalTitle}>Edit Order</Text>
                <Text style={styles.sectionLbl}>Fulfillment Method</Text>
                <View style={styles.tabsRowInline}>
                  {(['delivery', 'pickup'] as const).map((t) => (
                    <Pressable
                      key={t}
                      onPress={() => setEditType(t)}
                      style={[styles.tabChip, editType === t && styles.tabChipActive]}
                    >
                      <Text style={[styles.tabText, editType === t && styles.tabTextActive]}>
                        {t === 'delivery' ? 'Delivery' : 'Pickup'}
                      </Text>
                    </Pressable>
                  ))}
                </View>
                <TextInput value={editDate} onChangeText={setEditDate} placeholder="YYYY-MM-DD" placeholderTextColor={theme.muted} style={styles.input} />
                <TextInput value={editPhone} onChangeText={setEditPhone} placeholder="Phone Number (optional)" keyboardType="phone-pad" placeholderTextColor={theme.muted} style={styles.input} />
                <TextInput value={editNotes} onChangeText={setEditNotes} placeholder="Special instructions (optional)" placeholderTextColor={theme.muted} style={styles.input} />
                <View style={styles.modalBtns}>
                  <AppButton label="Cancel" variant="outline" onPress={() => setEditOrderOpen(false)} />
                  <AppButton label="Save Changes" loading={savingEdit} onPress={saveEditOrder} />
                </View>
              </View>
            </ScrollView>
          </KeyboardAvoidingView>
        </Modal>

        {/* Create Order Modal */}
        <Modal
          visible={createOpen}
          transparent
          animationType="slide"
          onRequestClose={resetCreate}
        >
          <KeyboardAvoidingView
            behavior={Platform.OS === 'ios' ? 'padding' : undefined}
            style={styles.modalBg}
          >
            <ScrollView contentContainerStyle={styles.modalScroll} keyboardShouldPersistTaps="handled">
              <View style={styles.modalCard}>
                <Text style={styles.modalTitle}>Create Order (Offline-Ready)</Text>

                <Text style={styles.sectionLbl}>Fulfillment Method</Text>
                <View style={styles.tabsRowInline}>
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

                <Text style={styles.sectionLbl}>Customer Name *</Text>
                <TextInput
                  value={customerNameInput}
                  onChangeText={handleCustomerNameChange}
                  placeholder="Type customer name (or pick below)"
                  placeholderTextColor={theme.muted}
                  style={styles.input}
                />
                {filteredCustomerChips.length > 0 ? (
                  <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 6 }}>
                    {filteredCustomerChips.map((c) => (
                      <Pressable
                        key={c.id}
                        onPress={() => {
                          setCustomerId(c.id);
                          setCustomerNameInput(c.name);
                          if (!recipientPhone && c.phone) {
                            setRecipientPhone(c.phone);
                          }
                        }}
                        style={[styles.selectChip, customerId === c.id && styles.selectChipActive]}
                      >
                        <Text style={[styles.selectText, customerId === c.id && styles.selectTextActive]}>
                          {c.name}
                        </Text>
                      </Pressable>
                    ))}
                  </ScrollView>
                ) : null}

                {/* All-in-One Product Picker Button */}
                <Text style={styles.sectionLbl}>Products</Text>
                <AppButton
                  label={
                    selectedItemCount > 0
                      ? `Choose Products (${selectedItemCount} selected · ${formatMoney(selectedSubtotal)})`
                      : 'Choose Products (All in One Place)'
                  }
                  variant="secondary"
                  icon="apps-outline"
                  fullWidth
                  onPress={() => setPickerOpen(true)}
                />

                {selectedEntries.length > 0 ? (
                  <View style={styles.sectionBox}>
                    {selectedEntries.map((e) => (
                      <View key={e.variant.id} style={styles.rowBetween}>
                        <Text style={styles.itemLine}>
                          {e.quantity}× {e.product?.name} ({e.variant.name})
                        </Text>
                        <Text style={[styles.itemLine, { fontWeight: '700' }]}>
                          {formatMoney(e.lineTotal)}
                        </Text>
                      </View>
                    ))}
                    <Text style={styles.balanceLine}>
                      Estimated Total: {formatMoney(createTotal)}
                    </Text>
                  </View>
                ) : null}

                <TextInput value={requestedDate} onChangeText={setRequestedDate} placeholder="YYYY-MM-DD (Asia/Manila)" placeholderTextColor={theme.muted} style={styles.input} />
                <TextInput value={recipientPhone} onChangeText={setRecipientPhone} placeholder="Phone Number (optional)" keyboardType="phone-pad" placeholderTextColor={theme.muted} style={styles.input} />
                <TextInput value={notes} onChangeText={setNotes} placeholder="Special instructions (optional)" placeholderTextColor={theme.muted} style={styles.input} />

                <View style={styles.modalBtns}>
                  <AppButton label="Cancel" variant="outline" onPress={resetCreate} disabled={creating} />
                  <AppButton
                    label="Create & Add"
                    variant="secondary"
                    loading={creating}
                    disabled={!customerNameInput.trim() || selectedEntries.length === 0}
                    onPress={() => createOrder(true)}
                  />
                  <AppButton
                    label="Create Order"
                    loading={creating}
                    disabled={!customerNameInput.trim() || selectedEntries.length === 0}
                    onPress={() => createOrder(false)}
                  />
                </View>
              </View>
            </ScrollView>
          </KeyboardAvoidingView>
        </Modal>

        {/* All-in-One Product Picker Modal */}
        <Modal
          visible={pickerOpen}
          transparent
          animationType="slide"
          onRequestClose={() => setPickerOpen(false)}
        >
          <View style={styles.modalBg}>
            <View style={[styles.modalCard, styles.pickerCard]}>
              <View style={styles.rowBetween}>
                <View>
                  <Text style={styles.modalTitle}>Choose Products</Text>
                  <Text style={styles.meta}>Tap + / − to pick items in one place</Text>
                </View>
                <AppButton
                  icon="close"
                  variant="icon"
                  onPress={() => setPickerOpen(false)}
                  accessibilityLabel="Close product picker"
                />
              </View>

              <TextInput
                value={pickerSearch}
                onChangeText={setPickerSearch}
                placeholder="Search products or sizes..."
                placeholderTextColor={theme.muted}
                style={styles.input}
              />

              <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 6, paddingBottom: 4 }}>
                {(['All', ...PRODUCT_CATEGORIES] as const).map((cat) => (
                  <Pressable
                    key={cat}
                    onPress={() => setPickerCategory(cat)}
                    style={[styles.tabChip, pickerCategory === cat && styles.tabChipActive]}
                  >
                    <Text style={[styles.tabText, pickerCategory === cat && styles.tabTextActive]}>
                      {cat}
                    </Text>
                  </Pressable>
                ))}
              </ScrollView>

              <FlatList
                data={pickerProducts}
                keyExtractor={(item) => item.product.id}
                style={{ maxHeight: 380 }}
                contentContainerStyle={{ gap: 10, paddingVertical: 6 }}
                ListEmptyComponent={
                  <Text style={styles.empty}>No matching products found.</Text>
                }
                renderItem={({ item: { product, variants: pVars } }) => {
                  const img = product.local_image_uri || product.image_url;
                  return (
                    <View style={styles.pickerItem}>
                      <View style={styles.pickerHeader}>
                        {img ? (
                          <Image source={{ uri: img }} style={styles.pickerThumb} />
                        ) : (
                          <View style={[styles.pickerThumb, styles.pickerThumbPlaceholder]}>
                            <Ionicons name="cafe-outline" size={20} color={theme.ink} />
                          </View>
                        )}
                        <View style={{ flex: 1 }}>
                          <Text style={styles.pickerProdName}>{product.name}</Text>
                          {product.category ? (
                            <Text style={styles.meta}>{product.category}</Text>
                          ) : null}
                        </View>
                      </View>
                      {pVars.map((v) => {
                        const q = selectedQtyMap[v.id] ?? 0;
                        return (
                          <View key={v.id} style={styles.pickerVarRow}>
                            <View style={{ flex: 1 }}>
                              <Text style={styles.pickerVarName}>{v.name}</Text>
                              <Text style={styles.pickerVarPrice}>{formatMoney(v.price)}</Text>
                            </View>
                            <View style={styles.stepper}>
                              <AppButton
                                icon="remove"
                                variant="icon"
                                onPress={() => bumpQty(v.id, -1)}
                                disabled={q === 0}
                                accessibilityLabel={`Decrease ${v.name}`}
                              />
                              <Text style={styles.stepperQty}>{q}</Text>
                              <AppButton
                                icon="add"
                                variant="icon"
                                onPress={() => bumpQty(v.id, 1)}
                                accessibilityLabel={`Increase ${v.name}`}
                              />
                            </View>
                          </View>
                        );
                      })}
                    </View>
                  );
                }}
              />

              <View style={styles.pickerFooter}>
                <View>
                  <Text style={styles.pickerTotalLbl}>{selectedItemCount} item(s)</Text>
                  <Text style={styles.pickerTotalVal}>{formatMoney(selectedSubtotal)}</Text>
                </View>
                <AppButton
                  label="Done"
                  icon="checkmark"
                  onPress={() => setPickerOpen(false)}
                />
              </View>
            </View>
          </View>
        </Modal>

        <ConfirmDialog
          visible={Boolean(completeConfirm)}
          title="Mark Order Completed?"
          message={`Confirm that ${getOrderLabel(completeConfirm?.order)} is ${completeConfirm?.step.label.toLowerCase() ?? 'complete'}.`}
          confirmLabel="Yes, Complete"
          onConfirm={() => {
            if (completeConfirm) {
              return executeToggleStep(completeConfirm.order, completeConfirm.step);
            }
          }}
          onCancel={() => setCompleteConfirm(null)}
        />

        <ConfirmDialog
          visible={Boolean(deleteTarget)}
          title="Delete Order?"
          message={`Are you sure you want to delete ${getOrderLabel(deleteTarget)}?`}
          confirmLabel="Delete"
          destructive
          onConfirm={confirmDeleteOrder}
          onCancel={() => setDeleteTarget(null)}
        />
      </SafeAreaView>
    </LiquidBackdrop>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: 'transparent' },
  addBtn: { ...glassCardDark, flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 14, paddingVertical: 8, minHeight: 38 },
  addBtnText: { color: '#FFFFFF', fontSize: 12, fontWeight: '600' },
  tabsRow: { flexDirection: 'row', gap: 8, paddingHorizontal: 16, paddingTop: 6, paddingBottom: 4 },
  successWrap: { paddingHorizontal: 16, paddingBottom: 4 },
  successBanner: {
    ...glassCard,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    padding: 12,
    borderColor: 'rgba(74, 222, 128, 0.35)',
    backgroundColor: 'rgba(20, 83, 45, 0.38)',
  },
  successTitle: { fontSize: 13, fontWeight: '700', color: theme.success },
  successSub: { fontSize: 11, color: theme.muted, marginTop: 1 },
  tabsRowInline: { flexDirection: 'row', gap: 8 },
  tabChip: { ...glassPill, paddingHorizontal: 14, paddingVertical: 7 },
  tabChipActive: { ...glassPillActive },
  tabText: { fontSize: 12, fontWeight: '600', color: theme.muted },
  tabTextActive: { color: '#FFFFFF' },
  body: { padding: 16, gap: 12, paddingBottom: 108 },
  empty: { textAlign: 'center', color: theme.muted, marginTop: 32, fontSize: 13 },
  card: { ...glassCard, padding: 16, gap: 6, marginBottom: 10 },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  rowGap: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  ref: { fontSize: 15, fontWeight: '700', color: theme.ink, letterSpacing: -0.2 },
  pending: { fontSize: 9, fontWeight: '700', color: theme.warning, backgroundColor: theme.warningSoft, paddingHorizontal: 7, paddingVertical: 2, borderRadius: 999 },
  total: { fontSize: 16, fontWeight: '700', color: theme.ink, letterSpacing: -0.3 },
  meta: { fontSize: 12, color: theme.muted },
  timestampMeta: { fontSize: 10, color: theme.muted },
  progressTrack: { height: 7, borderRadius: 999, backgroundColor: 'rgba(15, 23, 42, 0.08)', overflow: 'hidden', marginTop: 4 },
  progressFill: { height: '100%', borderRadius: 999 },
  progressLbl: { fontSize: 11, color: theme.muted },
  modalBg: { flex: 1, backgroundColor: 'rgba(0, 0, 0, 0.45)', justifyContent: 'center' },
  modalScroll: { padding: 16, justifyContent: 'center', flexGrow: 1 },
  modalCard: { ...glassModal, padding: 22, gap: 10 },
  pickerCard: { margin: 14, maxHeight: '90%' },
  modalTitle: { fontSize: 19, fontWeight: '700', color: theme.ink, letterSpacing: -0.3 },
  sectionBox: { backgroundColor: 'rgba(30, 58, 138, 0.22)', borderRadius: 16, padding: 12, gap: 4, borderWidth: 1, borderColor: 'rgba(191, 219, 254, 0.14)' },
  sectionLbl: { fontSize: 12, fontWeight: '600', color: theme.ink, marginTop: 4 },
  itemLine: { fontSize: 12, color: theme.ink },
  balanceLine: { fontSize: 12, fontWeight: '700', color: theme.ink, marginTop: 4 },
  stepRow: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 12, borderRadius: 16, borderWidth: 1, borderColor: 'rgba(191, 219, 254, 0.16)', backgroundColor: 'rgba(16, 24, 42, 0.56)', minHeight: 48 },
  stepRowDone: { backgroundColor: 'rgba(37, 99, 235, 0.24)', borderColor: 'rgba(96, 165, 250, 0.42)' },
  stepText: { fontSize: 13, fontWeight: '600', color: theme.ink, flex: 1 },
  stepTextDone: { color: theme.muted, textDecorationLine: 'line-through' },
  payRow: { flexDirection: 'row', gap: 8, marginTop: 6, alignItems: 'center' },
  selectChip: { ...glassPill, paddingHorizontal: 13, paddingVertical: 8 },
  selectChipActive: { ...glassPillActive },
  selectText: { fontSize: 12, fontWeight: '600', color: theme.muted },
  selectTextActive: { color: '#FFFFFF' },
  input: { ...glassInput, paddingHorizontal: 14, paddingVertical: 11, fontSize: 14, color: theme.ink },
  modalBtns: { flexDirection: 'row', justifyContent: 'flex-end', gap: 10, marginTop: 8, flexWrap: 'wrap' },
  pickerItem: { backgroundColor: 'rgba(16, 24, 42, 0.64)', borderRadius: 18, padding: 12, borderWidth: 1, borderColor: 'rgba(191, 219, 254, 0.18)', gap: 8 },
  pickerHeader: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  pickerThumb: { width: 44, height: 44, borderRadius: 12, backgroundColor: theme.surfaceAlt },
  pickerThumbPlaceholder: { alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(10,10,12,0.06)' },
  pickerProdName: { fontSize: 14, fontWeight: '700', color: theme.ink },
  pickerVarRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingTop: 6, borderTopWidth: 1, borderTopColor: 'rgba(191,219,254,0.12)' },
  pickerVarName: { fontSize: 13, fontWeight: '600', color: theme.ink },
  pickerVarPrice: { fontSize: 12, fontWeight: '700', color: theme.accent },
  stepper: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  stepperQty: { minWidth: 22, textAlign: 'center', fontSize: 15, fontWeight: '700', color: theme.ink },
  pickerFooter: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingTop: 10, borderTopWidth: 1, borderTopColor: 'rgba(191,219,254,0.16)' },
  pickerTotalLbl: { fontSize: 11, color: theme.muted, fontWeight: '600' },
  pickerTotalVal: { fontSize: 18, fontWeight: '700', color: theme.ink },
});
