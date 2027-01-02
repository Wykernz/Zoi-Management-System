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
import Animated, {
  FadeInDown,
  LinearTransition,
  useAnimatedStyle,
  useReducedMotion,
  useSharedValue,
  withSpring,
} from 'react-native-reanimated';
import { ACTIVE_FULFILLMENT_KEYS, buildChecklistSteps, fulfillmentStepLabel, generateUuid, localDb } from '@/db';
import { useSync } from '@/sync/SyncContext';
import { ScreenHeader } from '@/components/ScreenHeader';
import { LiquidBackdrop } from '@/components/LiquidBackdrop';
import { GlassSurface } from '@/components/GlassSurface';
import { AppButton } from '@/components/AppButton';
import { ConfirmDialog } from '@/components/ConfirmDialog';
import { SkeletonCard } from '@/components/SkeletonCard';
import { useResponsive } from '@/utils/responsive';
import { hapticLight, hapticMedium, hapticSuccess } from '@/utils/haptics';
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

const STATUS_LABEL: Record<Order['status'], string> = {
  draft: 'Draft',
  pending: 'Pending',
  confirmed: 'Confirmed',
  in_progress: 'In Progress',
  completed: 'Completed',
  cancelled: 'Cancelled',
};

const SPRING_PRESS = { damping: 16, stiffness: 260, mass: 0.7 };

const OrderCard = React.memo(function OrderCard({
  order,
  index,
  orderLabel,
  customerName,
  steps,
  onPress,
}: {
  order: Order;
  index: number;
  orderLabel: string;
  customerName: string;
  steps: OrderFulfillmentStep[];
  onPress: (o: Order) => void;
}) {
  const reducedMotion = useReducedMotion();
  const pressScale = useSharedValue(1);
  const animatedCardStyle = useAnimatedStyle(() => ({
    transform: [{ scale: pressScale.value }],
  }));

  const done = steps.filter((s) => s.is_completed).length;
  const pct = steps.length > 0 ? Math.round((done / steps.length) * 100) : 0;
  const isDelivery = order.fulfillment_type === 'delivery';
  const isCompleted = order.status === 'completed' || pct === 100;
  const isInProgress = order.status === 'in_progress' || (done > 0 && !isCompleted);

  const statusToneStyle = isCompleted
    ? styles.statusDone
    : isInProgress
      ? styles.statusActive
      : order.status === 'cancelled'
        ? styles.statusCancelled
        : styles.statusPending;

  const statusTextStyle = isCompleted
    ? styles.statusDoneText
    : isInProgress
      ? styles.statusActiveText
      : order.status === 'cancelled'
        ? styles.statusCancelledText
        : styles.statusPendingText;

  return (
    <Animated.View
      entering={
        reducedMotion
          ? undefined
          : FadeInDown.duration(260).delay(Math.min(index, 6) * 35)
      }
      layout={reducedMotion ? undefined : LinearTransition.springify().damping(18).stiffness(160)}
      style={animatedCardStyle}
    >
      <Pressable
        onPressIn={() => {
          if (!reducedMotion) pressScale.value = withSpring(0.98, SPRING_PRESS);
        }}
        onPressOut={() => {
          if (!reducedMotion) pressScale.value = withSpring(1, SPRING_PRESS);
        }}
        onPress={() => {
          hapticLight();
          onPress(order);
        }}
        style={styles.card}
        accessibilityRole="button"
        accessibilityLabel={`${customerName}, ${orderLabel}, ${formatMoney(order.total_amount)}`}
      >
        {/* Primary Row: Customer Name (dominant anchor) + Total */}
        <View style={styles.cardHeader}>
          <Text style={styles.customerName} numberOfLines={1}>
            {customerName}
          </Text>
          <Text style={styles.total}>{formatMoney(order.total_amount)}</Text>
        </View>

        {/* Secondary Metadata Row: Demoted #Order tag + Fulfillment + Date + Status */}
        <View style={styles.metaPillRow}>
          <View style={styles.orderNumPill}>
            <Text style={styles.orderNumText}>#{orderLabel}</Text>
          </View>
          <View style={styles.typePill}>
            <Ionicons
              name={isDelivery ? 'bicycle-outline' : 'bag-handle-outline'}
              size={12}
              color={theme.accent}
            />
            <Text style={styles.typePillText}>{isDelivery ? 'Delivery' : 'Pickup'}</Text>
          </View>
          <Text style={styles.dateCaption}>{formatManilaDate(order.requested_date)}</Text>
          <View style={[styles.statusPill, statusToneStyle]}>
            <Text style={[styles.statusPillText, statusTextStyle]}>
              {STATUS_LABEL[order.status] ?? order.status}
            </Text>
          </View>
          {order._pending ? (
            <View style={styles.pendingPill}>
              <Text style={styles.pending}>Saved offline</Text>
            </View>
          ) : null}
        </View>

        {/* Native Fulfillment Progress Track */}
        <View style={styles.progressTrack}>
          <View
            style={[
              styles.progressFill,
              {
                width: `${pct}%`,
                backgroundColor: isCompleted ? theme.success : theme.primary,
              },
            ]}
          />
        </View>

        <View style={styles.cardFooter}>
          <Text style={styles.progressLbl}>
            {done}/{steps.length} steps · {pct}% complete
          </Text>
          <Text style={styles.paidLbl}>
            Paid {formatMoney(order.amount_paid)}
          </Text>
        </View>
      </Pressable>
    </Animated.View>
  );
});

export default function OrdersScreen() {
  const { dataVersion, notifyLocalChange, triggerSync, status } = useSync();
  const { contentStyle } = useResponsive();
  const [loading, setLoading] = useState(true);
  const [orderSearch, setOrderSearch] = useState('');
  const [filterType, setFilterType] = useState<'all' | 'unpaid' | 'delivery' | 'pickup' | 'needs_sync'>('all');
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
  const [recordingPayment, setRecordingPayment] = useState(false);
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
  const [doneConfirmOrder, setDoneConfirmOrder] = useState<Order | null>(null);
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
    setOrders(
      o.sort((a, b) => {
        const dateCmp = (a.requested_date || '9999-99-99').localeCompare(
          b.requested_date || '9999-99-99',
        );
        if (dateCmp !== 0) return dateCmp;
        const timeCmp = (a.requested_time || '99:99').localeCompare(
          b.requested_time || '99:99',
        );
        if (timeCmp !== 0) return timeCmp;
        return (a.created_at ?? a.updated_at).localeCompare(
          b.created_at ?? b.updated_at,
        );
      }),
    );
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
  const deferredOrderSearch = useDeferredValue(orderSearch);
  const deferredPickerSearch = useDeferredValue(pickerSearch);

  const stepsByOrderMap = useMemo(() => {
    const map = new Map<string, OrderFulfillmentStep[]>();
    for (const s of allSteps) {
      if (!ACTIVE_FULFILLMENT_KEYS.has(s.step_key)) continue;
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

  const getOrderLabel = useCallback(
    (order: Order | null | undefined): string => {
      if (!order) return '';
      return orderLabelMap.get(order.id) ?? order.order_reference;
    },
    [orderLabelMap],
  );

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

  const pickerCategories = useMemo(() => {
    const seen = new Set<string>();
    const list: string[] = [];
    for (const c of PRODUCT_CATEGORIES) {
      const k = c.toLowerCase();
      if (!seen.has(k)) {
        seen.add(k);
        list.push(c);
      }
    }
    for (const p of products) {
      const c = (p.category ?? '').trim();
      const k = c.toLowerCase();
      if (k && !seen.has(k)) {
        seen.add(k);
        list.push(c);
      }
    }
    return list;
  }, [products]);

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

      // Swap method-specific checklist steps when switching Delivery <-> Pickup
      if (editType !== selectedOrder.fulfillment_type) {
        const targetDefs = buildChecklistSteps(updated.id, editType);
        const targetKeys = new Set(targetDefs.map((d) => d.step_key));
        const existingOrderSteps = allSteps.filter((s) => s.order_id === updated.id);
        const existingKeys = new Set(existingOrderSteps.map((s) => s.step_key));

        for (const oldStep of existingOrderSteps) {
          if (!targetKeys.has(oldStep.step_key)) {
            await localDb.put('order_fulfillment_steps', {
              ...oldStep,
              deleted_at: ts,
              updated_at: ts,
              _pending: true,
            });
            await localDb.enqueueMutation({
              idempotency_key: generateUuid(),
              entity: 'order_fulfillment_steps',
              action: 'delete',
              record_id: oldStep.id,
              updated_at: ts,
              data: { id: oldStep.id, deleted_at: ts },
            });
          }
        }

        for (const newStep of targetDefs) {
          if (!existingKeys.has(newStep.step_key)) {
            await localDb.put('order_fulfillment_steps', newStep);
            await localDb.enqueueMutation({
              idempotency_key: generateUuid(),
              entity: 'order_fulfillment_steps',
              action: 'create',
              record_id: newStep.id,
              updated_at: ts,
              data: newStep,
            });
          }
        }
      }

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
    const isPaymentStep = step.step_key === 'payment_verified';
    const totalAmt = Number(order.total_amount || 0);
    const currentPaid = Number(order.amount_paid || 0);
    const nextPaymentStatus: Order['payment_status'] = isPaymentStep
      ? targetCompleted
        ? 'fully_paid'
        : currentPaid >= totalAmt && totalAmt > 0
          ? 'unpaid'
          : order.payment_status
      : order.payment_status;
    const nextAmountPaid = isPaymentStep
      ? targetCompleted
        ? Math.max(currentPaid, totalAmt)
        : 0
      : order.amount_paid;

    const updatedOrder: Order = {
      ...order,
      status: nextStatus,
      payment_status: nextPaymentStatus,
      amount_paid: nextAmountPaid,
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
    if (finalDone) {
      hapticSuccess();
    } else {
      hapticLight();
    }
    notifyLocalChange();
  };

  const toggleStep = async (order: Order, step: OrderFulfillmentStep) => {
    const targetCompleted = !step.is_completed;
    const isFinal = step.step_key === 'delivered' || step.step_key === 'picked_up';
    if (targetCompleted && isFinal) {
      hapticMedium();
      setCompleteConfirm({ order, step });
      return;
    }
    await executeToggleStep(order, step);
  };

  const markOrderDone = async (order: Order) => {
    const ts = nowIso();
    const requiredDefs = buildChecklistSteps(order.id, order.fulfillment_type);
    const existingForOrder = allSteps.filter((s) => s.order_id === order.id);

    for (const def of requiredDefs) {
      const existing = existingForOrder.find((s) => s.step_key === def.step_key);
      if (existing) {
        if (!existing.is_completed) {
          const updatedStep: OrderFulfillmentStep = {
            ...existing,
            label: def.label,
            sort_order: def.sort_order,
            is_completed: true,
            completed_at: ts,
            updated_at: ts,
            _pending: true,
          };
          await localDb.put('order_fulfillment_steps', updatedStep);
          await localDb.enqueueMutation({
            idempotency_key: generateUuid(),
            entity: 'order_fulfillment_steps',
            action: 'update',
            record_id: existing.id,
            updated_at: ts,
            data: updatedStep,
          });
        }
      } else {
        const createdStep: OrderFulfillmentStep = {
          ...def,
          is_completed: true,
          completed_at: ts,
          created_at: ts,
          updated_at: ts,
          _pending: true,
        };
        await localDb.put('order_fulfillment_steps', createdStep);
        await localDb.enqueueMutation({
          idempotency_key: generateUuid(),
          entity: 'order_fulfillment_steps',
          action: 'create',
          record_id: createdStep.id,
          updated_at: ts,
          data: createdStep,
        });
      }
    }

    const updatedOrder: Order = {
      ...order,
      status: 'completed',
      fulfillment_status: 'fulfilled',
      payment_status: 'fully_paid',
      amount_paid: Math.max(Number(order.amount_paid || 0), Number(order.total_amount || 0)),
      completed_at: ts,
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
    setDoneConfirmOrder(null);
    hapticSuccess();
    notifyLocalChange();
  };

  const recordPayment = async (order: Order) => {
    if (recordingPayment) return;
    const total = Number(order.total_amount || 0);
    const alreadyPaid = Number(order.amount_paid || 0);
    const remaining = Math.max(0, Math.round((total - alreadyPaid) * 100) / 100);
    const rawAmt = Math.round(Number(payAmount) * 100) / 100;
    if (!Number.isFinite(rawAmt) || rawAmt <= 0 || remaining <= 0) return;
    const amt = Math.min(rawAmt, remaining);

    setRecordingPayment(true);
    try {
      const ts = nowIso();
      const payId = generateUuid();
      const payment: Payment = {
        id: payId,
        order_id: order.id,
        payment_type: amt >= remaining ? 'payment' : 'down_payment',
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

      const newPaid = Math.min(total, Math.round((alreadyPaid + amt) * 100) / 100);
      const isNowFullyPaid = total > 0 && newPaid >= total - 0.005;
      const updatedOrder: Order = {
        ...order,
        amount_paid: newPaid,
        payment_status: isNowFullyPaid ? 'fully_paid' : 'partially_paid',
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

      // Keep the Paid checklist step in sync when an order becomes fully paid
      if (isNowFullyPaid) {
        const payStep = allSteps.find(
          (s) => s.order_id === order.id && s.step_key === 'payment_verified' && !s.deleted_at,
        );
        if (payStep && !payStep.is_completed) {
          const updatedStep: OrderFulfillmentStep = {
            ...payStep,
            is_completed: true,
            completed_at: ts,
            updated_at: ts,
            _pending: true,
          };
          await localDb.put('order_fulfillment_steps', updatedStep);
          await localDb.enqueueMutation({
            idempotency_key: generateUuid(),
            entity: 'order_fulfillment_steps',
            action: 'update',
            record_id: payStep.id,
            updated_at: ts,
            data: updatedStep,
          });
        }
      }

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
      hapticSuccess();
      notifyLocalChange();
    } finally {
      setRecordingPayment(false);
    }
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

  const activeOrdersCount = useMemo(
    () => orders.filter((o) => o.status !== 'completed' && o.status !== 'cancelled').length,
    [orders],
  );
  const pendingOrdersCount = useMemo(
    () => orders.filter((o) => o.status === 'pending' || o.status === 'draft').length,
    [orders],
  );
  const paidStepOrderIds = useMemo(() => {
    const set = new Set<string>();
    for (const s of allSteps) {
      if (!s.deleted_at && s.step_key === 'payment_verified' && s.is_completed) {
        set.add(s.order_id);
      }
    }
    return set;
  }, [allSteps]);

  const isOrderUnpaid = useCallback(
    (o: Order) =>
      o.status !== 'cancelled' &&
      o.payment_status !== 'fully_paid' &&
      !paidStepOrderIds.has(o.id) &&
      Number(o.total_amount || 0) - Number(o.amount_paid || 0) > 0.009,
    [paidStepOrderIds],
  );

  const unpaidCount = useMemo(
    () => orders.filter(isOrderUnpaid).length,
    [orders, isOrderUnpaid],
  );
  const needsSyncCount = useMemo(
    () => orders.filter((o) => o._pending).length,
    [orders],
  );

  const visibleOrders = useMemo(() => {
    const q = deferredOrderSearch.trim().toLowerCase();
    return orders.filter((o) => {
      if (filterType === 'delivery' && o.fulfillment_type !== 'delivery') return false;
      if (filterType === 'pickup' && o.fulfillment_type !== 'pickup') return false;
      if (filterType === 'unpaid' && !isOrderUnpaid(o)) {
        return false;
      }
      if (filterType === 'needs_sync' && !o._pending) return false;
      if (!q) return true;
      const cName = (customerMap.get(o.customer_id) ?? '').toLowerCase();
      const label = (orderLabelMap.get(o.id) ?? o.order_reference).toLowerCase();
      const phone = (o.recipient_phone ?? '').toLowerCase();
      const instr = (o.special_instructions ?? '').toLowerCase();
      return cName.includes(q) || label.includes(q) || phone.includes(q) || instr.includes(q);
    });
  }, [orders, filterType, deferredOrderSearch, customerMap, orderLabelMap]);

  const renderOrderCard = useCallback(
    ({ item: o, index }: { item: Order; index: number }) => (
      <OrderCard
        order={o}
        index={index}
        orderLabel={getOrderLabel(o)}
        customerName={customerMap.get(o.customer_id) ?? 'Customer'}
        steps={stepsByOrderMap.get(o.id) ?? []}
        onPress={setSelectedOrder}
      />
    ),
    [customerMap, getOrderLabel, stepsByOrderMap],
  );

  const selectedSteps = selectedOrder
    ? (() => {
        const allowedKeys = new Set(
          selectedOrder.fulfillment_type === 'delivery'
            ? ['payment_verified', 'delivered']
            : ['payment_verified', 'picked_up'],
        );
        return allSteps
          .filter((s) => s.order_id === selectedOrder.id && allowedKeys.has(s.step_key))
          .sort((a, b) => a.sort_order - b.sort_order);
      })()
    : [];
  const selectedItems = selectedOrder
    ? allItems.filter((i) => i.order_id === selectedOrder.id)
    : [];
  const selectedCustomerName = selectedOrder
    ? customerMap.get(selectedOrder.customer_id) ?? 'Customer'
    : 'Customer';

  return (
    <LiquidBackdrop>
      <SafeAreaView style={styles.safe} edges={['top']}>
        <ScreenHeader
          title="Orders"
          subtitle={`${activeOrdersCount} active · ${pendingOrdersCount} pending`}
          right={
            <Pressable
              onPress={() => {
                hapticLight();
                setCustomerId('');
                setCustomerNameInput('');
                setSelectedQtyMap({});
                setCreateOpen(true);
              }}
              style={({ pressed }) => [styles.addBtn, pressed && { opacity: 0.85, transform: [{ scale: 0.96 }] }]}
              accessibilityRole="button"
              accessibilityLabel="New order"
            >
              <Ionicons name="add" size={18} color="#FFFFFF" />
              <Text style={styles.addBtnText}>New</Text>
            </Pressable>
          }
        />

        {/* Post-create success banner */}
        {lastCreatedLabel ? (
          <View style={[styles.successWrap, contentStyle]}>
            <View style={styles.successBanner}>
              <View style={{ flex: 1 }}>
                <Text style={styles.successTitle}>Created {lastCreatedLabel}</Text>
                <Text style={styles.successSub}>Saved locally and ready for the next order.</Text>
              </View>
              <AppButton
                label="+ Add New"
                compact
                onPress={() => {
                  hapticLight();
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

        {/* Search & Quick Filter Chips */}
        <View style={[styles.filterBar, contentStyle]}>
          <View style={styles.searchWrap}>
            <Ionicons name="search" size={17} color={theme.muted} />
            <TextInput
              value={orderSearch}
              onChangeText={setOrderSearch}
              placeholder="Search customer, order #, or phone..."
              placeholderTextColor={theme.muted}
              style={styles.searchInput}
            />
            {orderSearch.length > 0 ? (
              <Pressable
                onPress={() => setOrderSearch('')}
                hitSlop={10}
                accessibilityLabel="Clear order search"
              >
                <Ionicons name="close-circle" size={18} color={theme.muted} />
              </Pressable>
            ) : null}
          </View>
          <ScrollView
            horizontal
            showsHorizontalScrollIndicator={false}
            contentContainerStyle={styles.filterChipsScroll}
          >
            {(
              [
                { key: 'all', label: 'All' },
                { key: 'unpaid', label: unpaidCount > 0 ? `Unpaid (${unpaidCount})` : 'Unpaid' },
                { key: 'delivery', label: 'Delivery' },
                { key: 'pickup', label: 'Pickup' },
                { key: 'needs_sync', label: needsSyncCount > 0 ? `Needs Sync (${needsSyncCount})` : 'Needs Sync' },
              ] as const
            ).map((chip) => {
              const active = filterType === chip.key;
              return (
                <Pressable
                  key={chip.key}
                  onPress={() => {
                    hapticLight();
                    setFilterType(chip.key);
                  }}
                  style={[styles.filterChip, active && styles.filterChipActive]}
                  accessibilityRole="button"
                  accessibilityState={{ selected: active }}
                >
                  <Text style={[styles.filterChipText, active && styles.filterChipTextActive]}>
                    {chip.label}
                  </Text>
                </Pressable>
              );
            })}
          </ScrollView>
        </View>

        <FlatList
          data={visibleOrders}
          keyExtractor={(item) => item.id}
          renderItem={renderOrderCard}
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
              <View style={styles.emptyWrap}>
                <Ionicons name="receipt-outline" size={34} color={theme.muted} />
                <Text style={styles.empty}>No orders yet. Tap + New to create one offline.</Text>
              </View>
            )
          }
        />

        {/* Native Bottom-Sheet Order Detail & Interactive 6-Step Fulfillment Checklist */}
        <Modal
          visible={Boolean(selectedOrder)}
          transparent
          animationType="slide"
          onRequestClose={() => setSelectedOrder(null)}
        >
          <KeyboardAvoidingView
            behavior={Platform.OS === 'ios' ? 'padding' : undefined}
            style={styles.sheetOverlay}
          >
            <Pressable style={styles.sheetBackdropTap} onPress={() => setSelectedOrder(null)} />
            {selectedOrder ? (
              <GlassSurface intensity={65} borderRadius={28} style={styles.sheetCard}>
                <View style={styles.grabHandle} />
                <ScrollView
                  showsVerticalScrollIndicator={false}
                  keyboardShouldPersistTaps="handled"
                  contentContainerStyle={styles.sheetContent}
                >
                  <View style={styles.rowBetween}>
                    <Text style={styles.sheetCustomerTitle} numberOfLines={2}>
                      {selectedCustomerName}
                    </Text>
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

                  <View style={styles.metaPillRow}>
                    <View style={styles.orderNumPill}>
                      <Text style={styles.orderNumText}>#{getOrderLabel(selectedOrder)}</Text>
                    </View>
                    <View style={styles.typePill}>
                      <Ionicons
                        name={selectedOrder.fulfillment_type === 'delivery' ? 'bicycle-outline' : 'bag-handle-outline'}
                        size={12}
                        color={theme.accent}
                      />
                      <Text style={styles.typePillText}>
                        {selectedOrder.fulfillment_type === 'delivery' ? 'Delivery' : 'Pickup'}
                      </Text>
                    </View>
                    <View style={styles.statusPill}>
                      <Text style={styles.statusPillText}>
                        {STATUS_LABEL[selectedOrder.status] ?? selectedOrder.status}
                      </Text>
                    </View>
                  </View>

                  <Text style={styles.meta}>
                    Requested: {formatManilaDate(selectedOrder.requested_date)}
                    {selectedOrder.recipient_phone ? ` · ${selectedOrder.recipient_phone}` : ''}
                  </Text>
                  <Text style={styles.timestampMeta}>
                    Created {formatManilaDateTime(selectedOrder.created_at)} · Updated {formatManilaDateTime(selectedOrder.updated_at)}
                  </Text>

                  {/* Items */}
                  <View style={styles.sectionBox}>
                    <Text style={styles.sectionLbl}>Order Items</Text>
                    {selectedItems.map((item) => (
                      <View key={item.id} style={styles.rowBetween}>
                        <Text style={styles.itemLine}>
                          {item.quantity}× {item.product_name_snapshot} ({item.variant_name_snapshot})
                        </Text>
                        <Text style={[styles.itemLine, { fontWeight: '700' }]}>
                          {formatMoney(item.line_total)}
                        </Text>
                      </View>
                    ))}
                    <View style={styles.balanceDivider} />
                    <View style={styles.rowBetween}>
                      <Text style={styles.balanceLine}>Total {formatMoney(selectedOrder.total_amount)}</Text>
                      <Text style={styles.paidLbl}>Paid {formatMoney(selectedOrder.amount_paid)}</Text>
                    </View>
                  </View>

                  {/* Interactive Fulfillment Checklist (Payment & Delivered/Picked Up) */}
                  <Text style={styles.sectionLbl}>Order Fulfillment</Text>
                  <View style={{ gap: 8 }}>
                    {selectedSteps.map((step) => (
                      <Pressable
                        key={step.id}
                        onPress={() => toggleStep(selectedOrder, step)}
                        style={({ pressed }) => [
                          styles.stepRow,
                          step.is_completed && styles.stepRowDone,
                          pressed && { opacity: 0.88, transform: [{ scale: 0.99 }] },
                        ]}
                        accessibilityRole="checkbox"
                        accessibilityState={{ checked: step.is_completed }}
                      >
                        <Ionicons
                          name={step.is_completed ? 'checkmark-circle' : 'ellipse-outline'}
                          size={24}
                          color={step.is_completed ? theme.success : theme.muted}
                        />
                        <View style={{ flex: 1 }}>
                          <Text style={[styles.stepText, step.is_completed && styles.stepTextDone]}>
                            {fulfillmentStepLabel(step.step_key, step.label)}
                          </Text>
                          {step.is_completed && step.completed_at ? (
                            <Text style={styles.stepTime}>
                              Completed {formatManilaDateTime(step.completed_at)}
                            </Text>
                          ) : null}
                        </View>
                      </Pressable>
                    ))}
                  </View>

                  {selectedOrder.status === 'completed' ? (
                    <View style={styles.orderDoneBadge}>
                      <Ionicons name="checkmark-done-circle" size={20} color={theme.success} />
                      <Text style={styles.orderDoneText}>Order Done</Text>
                    </View>
                  ) : (
                    <AppButton
                      label="Done Order"
                      icon="checkmark-done-outline"
                      fullWidth
                      onPress={() => {
                        hapticMedium();
                        setDoneConfirmOrder(selectedOrder);
                      }}
                    />
                  )}

                  {/* Quick Payment */}
                  {isOrderUnpaid(selectedOrder) ? (
                    <View style={styles.payRow}>
                      <TextInput
                        value={payAmount}
                        onChangeText={setPayAmount}
                        placeholder="Record payment (₱)"
                        keyboardType="decimal-pad"
                        placeholderTextColor={theme.muted}
                        style={[styles.input, { flex: 1 }]}
                      />
                      <AppButton
                        label="Pay"
                        loading={recordingPayment}
                        onPress={() => recordPayment(selectedOrder)}
                      />
                    </View>
                  ) : null}
                </ScrollView>
              </GlassSurface>
            ) : null}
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

                {(!customerNameInput.trim() || selectedEntries.length === 0) ? (
                  <Text style={styles.validationHint}>
                    {!customerNameInput.trim()
                      ? 'Enter a customer name to continue.'
                      : 'Choose at least one product to continue.'}
                  </Text>
                ) : null}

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
                {(['All', ...pickerCategories] as const).map((cat) => (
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
          visible={Boolean(doneConfirmOrder)}
          title="Done Order?"
          message={`Mark ${getOrderLabel(doneConfirmOrder)} (${customerMap.get(doneConfirmOrder?.customer_id ?? '') ?? 'Customer'}) as Paid, Delivered, and Done?`}
          confirmLabel="Yes, Done"
          onConfirm={() => {
            if (doneConfirmOrder) {
              return markOrderDone(doneConfirmOrder);
            }
          }}
          onCancel={() => setDoneConfirmOrder(null)}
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
  addBtn: { ...glassCardDark, flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 14, paddingVertical: 10, minHeight: 44 },
  addBtnText: { color: '#FFFFFF', fontSize: 13, fontWeight: '600' },
  filterBar: { paddingHorizontal: 16, paddingTop: 2, paddingBottom: 6, gap: 8 },
  searchWrap: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    minHeight: 44,
    paddingHorizontal: 14,
    borderRadius: 14,
    backgroundColor: 'rgba(15, 23, 42, 0.56)',
    borderWidth: 1,
    borderColor: 'rgba(191, 219, 254, 0.16)',
  },
  searchInput: {
    flex: 1,
    fontSize: 14,
    color: '#FFFFFF',
    paddingVertical: 10,
  },
  filterChipsScroll: { gap: 8, paddingVertical: 2 },
  filterChip: {
    ...glassPill,
    paddingHorizontal: 14,
    paddingVertical: 9,
    minHeight: 40,
    justifyContent: 'center',
  },
  filterChipActive: { ...glassPillActive },
  filterChipText: { fontSize: 12, fontWeight: '600', color: 'rgba(226, 232, 240, 0.78)' },
  filterChipTextActive: { color: '#FFFFFF', fontWeight: '700' },
  validationHint: { fontSize: 12, color: '#FCD34D', fontWeight: '500', marginTop: 2 },
  successWrap: { paddingHorizontal: 16, paddingBottom: 6 },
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
  emptyWrap: { alignItems: 'center', justifyContent: 'center', marginTop: 48, gap: 10 },
  empty: { textAlign: 'center', color: theme.muted, fontSize: 13 },
  card: { ...glassCard, padding: 16, gap: 9, marginBottom: 10 },
  cardHeader: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 12 },
  customerName: {
    flex: 1,
    fontSize: 18,
    fontWeight: '700',
    color: theme.ink,
    letterSpacing: -0.35,
  },
  total: { fontSize: 17, fontWeight: '700', color: theme.accent, letterSpacing: -0.3 },
  metaPillRow: { flexDirection: 'row', alignItems: 'center', flexWrap: 'wrap', gap: 6 },
  orderNumPill: {
    paddingHorizontal: 8,
    paddingVertical: 2.5,
    borderRadius: 999,
    backgroundColor: 'rgba(247, 233, 178, 0.10)',
    borderWidth: 1,
    borderColor: 'rgba(247, 233, 178, 0.20)',
  },
  orderNumText: { fontSize: 11, fontWeight: '600', color: theme.muted },
  typePill: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    paddingHorizontal: 8,
    paddingVertical: 2.5,
    borderRadius: 999,
    backgroundColor: 'rgba(249, 147, 51, 0.18)',
  },
  typePillText: { fontSize: 11, fontWeight: '600', color: theme.accent },
  dateCaption: { fontSize: 11, fontWeight: '500', color: theme.muted },
  statusPill: {
    paddingHorizontal: 8,
    paddingVertical: 2.5,
    borderRadius: 999,
    backgroundColor: 'rgba(148, 163, 184, 0.16)',
  },
  statusPillText: { fontSize: 10, fontWeight: '700', color: theme.ink, textTransform: 'uppercase', letterSpacing: 0.3 },
  statusPending: { backgroundColor: 'rgba(251, 191, 36, 0.16)' },
  statusPendingText: { color: '#FCD34D' },
  statusActive: { backgroundColor: 'rgba(59, 130, 246, 0.22)' },
  statusActiveText: { color: '#93C5FD' },
  statusDone: { backgroundColor: 'rgba(34, 197, 94, 0.2)' },
  statusDoneText: { color: '#86EFAC' },
  statusCancelled: { backgroundColor: 'rgba(239, 68, 68, 0.2)' },
  statusCancelledText: { color: '#FCA5A5' },
  pendingPill: {
    backgroundColor: theme.warningSoft,
    paddingHorizontal: 7,
    paddingVertical: 2,
    borderRadius: 999,
  },
  pending: { fontSize: 10, fontWeight: '700', color: theme.warning },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  rowGap: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  cardFooter: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  meta: { fontSize: 12, color: theme.muted },
  timestampMeta: { fontSize: 10, color: theme.muted },
  progressTrack: { height: 7, borderRadius: 999, backgroundColor: 'rgba(191, 219, 254, 0.14)', overflow: 'hidden', marginTop: 2 },
  progressFill: { height: '100%', borderRadius: 999 },
  progressLbl: { fontSize: 11, fontWeight: '600', color: 'rgba(226, 232, 240, 0.78)' },
  paidLbl: { fontSize: 11, fontWeight: '600', color: theme.accent },
  sheetOverlay: { flex: 1, backgroundColor: 'rgba(2, 6, 23, 0.56)', justifyContent: 'flex-end' },
  sheetBackdropTap: { flex: 1 },
  sheetCard: {
    borderBottomLeftRadius: 0,
    borderBottomRightRadius: 0,
    borderTopLeftRadius: 28,
    borderTopRightRadius: 28,
    borderWidth: 1,
    borderColor: 'rgba(247, 233, 178, 0.24)',
    maxHeight: '90%',
    paddingTop: 10,
  },
  grabHandle: {
    alignSelf: 'center',
    width: 40,
    height: 4,
    borderRadius: 999,
    backgroundColor: 'rgba(148, 163, 184, 0.42)',
    marginBottom: 10,
  },
  sheetContent: { paddingHorizontal: 20, paddingBottom: 34, gap: 10 },
  sheetCustomerTitle: {
    flex: 1,
    fontSize: 22,
    fontWeight: '700',
    color: '#FFFFFF',
    letterSpacing: -0.4,
  },
  modalBg: { flex: 1, backgroundColor: 'rgba(0, 0, 0, 0.45)', justifyContent: 'center' },
  modalScroll: { padding: 16, justifyContent: 'center', flexGrow: 1 },
  modalCard: { ...glassModal, padding: 22, gap: 10 },
  pickerCard: { margin: 14, maxHeight: '90%' },
  modalTitle: { fontSize: 19, fontWeight: '700', color: theme.ink, letterSpacing: -0.3 },
  sectionBox: { backgroundColor: 'rgba(30, 58, 138, 0.22)', borderRadius: 16, padding: 14, gap: 6, borderWidth: 1, borderColor: 'rgba(191, 219, 254, 0.14)' },
  balanceDivider: { height: 1, backgroundColor: 'rgba(191, 219, 254, 0.14)', marginVertical: 4 },
  sectionLbl: { fontSize: 12, fontWeight: '700', color: 'rgba(226, 232, 240, 0.85)', textTransform: 'uppercase', letterSpacing: 0.4, marginTop: 4 },
  itemLine: { fontSize: 13, color: theme.ink },
  balanceLine: { fontSize: 13, fontWeight: '700', color: '#FFFFFF' },
  stepRow: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, borderRadius: 16, borderWidth: 1, borderColor: 'rgba(191, 219, 254, 0.16)', backgroundColor: 'rgba(16, 24, 42, 0.62)', minHeight: 52 },
  stepRowDone: { backgroundColor: 'rgba(20, 83, 45, 0.34)', borderColor: 'rgba(74, 222, 128, 0.42)' },
  stepText: { fontSize: 14, fontWeight: '600', color: theme.ink },
  stepTextDone: { color: 'rgba(226, 232, 240, 0.72)', textDecorationLine: 'line-through' },
  stepTime: { fontSize: 10, color: '#86EFAC', marginTop: 2 },
  orderDoneBadge: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    paddingVertical: 12,
    borderRadius: 16,
    backgroundColor: 'rgba(20, 83, 45, 0.38)',
    borderWidth: 1,
    borderColor: 'rgba(74, 222, 128, 0.42)',
    minHeight: 48,
  },
  orderDoneText: { fontSize: 14, fontWeight: '700', color: '#86EFAC' },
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
