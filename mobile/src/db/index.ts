import { localDb } from './localDb';
import { nowIso, todayIsoDate } from '@/theme';
import { manilaDateDaysAgo, manilaWeekBounds, toManilaDateKey } from '@/utils/datetime';
import type {
  DashboardKpis,
  Expense,
  FulfillmentType,
  InventoryItem,
  Order,
  OrderFulfillmentStep,
  OrderItem,
} from '@/types/models';

export { localDb };

export function generateUuid(): string {
  if (typeof globalThis.crypto !== 'undefined' && typeof globalThis.crypto.randomUUID === 'function') {
    return globalThis.crypto.randomUUID();
  }
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
    const r = (Math.random() * 16) | 0;
    const v = c === 'x' ? r : (r & 0x3) | 0x8;
    return v.toString(16);
  });
}

export const ACTIVE_FULFILLMENT_KEYS = new Set([
  'payment_verified',
  'delivered',
  'picked_up',
]);

export function fulfillmentStepLabel(stepKey: string, fallback: string): string {
  if (stepKey === 'payment_verified') return 'Paid';
  if (stepKey === 'delivered' || stepKey === 'picked_up') return 'Delivered';
  return fallback;
}

export function buildChecklistSteps(orderId: string, type: FulfillmentType): OrderFulfillmentStep[] {
  const ts = nowIso();
  const defs = [
    { step_key: 'payment_verified', label: 'Paid', sort_order: 1 },
    type === 'delivery'
      ? { step_key: 'delivered', label: 'Delivered', sort_order: 2 }
      : { step_key: 'picked_up', label: 'Delivered', sort_order: 2 },
  ];

  return defs.map((def) => ({
    id: generateUuid(),
    order_id: orderId,
    step_key: def.step_key,
    label: def.label,
    sort_order: def.sort_order,
    is_completed: false,
    completed_at: null,
    created_at: ts,
    updated_at: ts,
    _pending: true,
  }));
}

export function safeNum(value: unknown): number {
  const n = Number(value ?? 0);
  return Number.isFinite(n) ? n : 0;
}

export function computeDashboardKpis(
  orders: Order[],
  expenses: Expense[],
  inventory: InventoryItem[],
  steps: OrderFulfillmentStep[] = [],
): DashboardKpis {
  const today = todayIsoDate();
  const monthPrefix = today.slice(0, 7);
  const { start: weekStart, end: weekEnd } = manilaWeekBounds();

  const paidStepOrderIds = new Set<string>();
  for (const s of steps) {
    if (!s.deleted_at && s.step_key === 'payment_verified' && s.is_completed) {
      paidStepOrderIds.add(s.order_id);
    }
  }

  const activeOrders = orders.filter((o) => o.status !== 'cancelled' && !o.deleted_at);

  const orderBusinessDay = (o: Order): string =>
    toManilaDateKey(o.created_at || o.requested_date || o.updated_at);

  const salesToday = activeOrders
    .filter((o) => orderBusinessDay(o) === today)
    .reduce((sum, o) => sum + safeNum(o.total_amount), 0);

  const weekOrders = activeOrders.filter((o) => {
    const day = orderBusinessDay(o);
    return day >= weekStart && day <= weekEnd;
  });
  const salesWeek = weekOrders.reduce((sum, o) => sum + safeNum(o.total_amount), 0);

  const salesMonth = activeOrders
    .filter((o) => orderBusinessDay(o).slice(0, 7) === monthPrefix)
    .reduce((sum, o) => sum + safeNum(o.total_amount), 0);

  const salesAllTime = activeOrders.reduce((sum, o) => sum + safeNum(o.total_amount), 0);

  const activeExpenses = expenses.filter((e) => !e.deleted_at);
  const expensesToday = activeExpenses
    .filter((e) => toManilaDateKey(e.expense_date) === today)
    .reduce((sum, e) => sum + safeNum(e.amount), 0);
  const expensesWeek = activeExpenses
    .filter((e) => {
      const day = toManilaDateKey(e.expense_date);
      return day >= weekStart && day <= weekEnd;
    })
    .reduce((sum, e) => sum + safeNum(e.amount), 0);
  const expensesMonth = activeExpenses
    .filter((e) => toManilaDateKey(e.expense_date).slice(0, 7) === monthPrefix)
    .reduce((sum, e) => sum + safeNum(e.amount), 0);
  const expensesAllTime = activeExpenses.reduce((sum, e) => sum + safeNum(e.amount), 0);

  const isOrderPaid = (o: Order): boolean =>
    o.payment_status === 'fully_paid' ||
    paidStepOrderIds.has(o.id) ||
    (safeNum(o.total_amount) > 0 && safeNum(o.amount_paid) >= safeNum(o.total_amount) - 0.005);

  const unpaidOrders = activeOrders.filter((o) => !isOrderPaid(o) && safeNum(o.total_amount) > 0);
  const unpaidBalance = unpaidOrders.reduce(
    (sum, o) => sum + Math.max(0, safeNum(o.total_amount) - safeNum(o.amount_paid)),
    0,
  );

  const lowStockCount = inventory.filter(
    (i) => !i.deleted_at && safeNum(i.current_stock) <= safeNum(i.reorder_level),
  ).length;

  const trend: DashboardKpis['trend'] = [];
  for (let i = 13; i >= 0; i--) {
    const { key, label } = manilaDateDaysAgo(i);
    const dayOrders = activeOrders.filter((o) => orderBusinessDay(o) === key);
    trend.push({
      date: key,
      label,
      sales: Math.round(dayOrders.reduce((s, o) => s + safeNum(o.total_amount), 0) * 100) / 100,
      orders: dayOrders.length,
    });
  }

  return {
    sales_today: Math.round(salesToday * 100) / 100,
    sales_this_week: Math.round(salesWeek * 100) / 100,
    sales_this_month: Math.round(salesMonth * 100) / 100,
    sales_all_time: Math.round(salesAllTime * 100) / 100,
    orders_this_week: weekOrders.length,
    expenses_today: Math.round(expensesToday * 100) / 100,
    expenses_this_week: Math.round(expensesWeek * 100) / 100,
    expenses_this_month: Math.round(expensesMonth * 100) / 100,
    expenses_all_time: Math.round(expensesAllTime * 100) / 100,
    net_profit_this_week: Math.round((salesWeek - expensesWeek) * 100) / 100,
    net_profit_this_month: Math.round((salesMonth - expensesMonth) * 100) / 100,
    net_profit_all_time: Math.round((salesAllTime - expensesAllTime) * 100) / 100,
    total_orders: activeOrders.length,
    pending_orders: orders.filter((o) => !o.deleted_at && (o.status === 'pending' || o.status === 'draft')).length,
    in_progress_orders: orders.filter((o) => !o.deleted_at && (o.status === 'confirmed' || o.status === 'in_progress')).length,
    completed_orders: orders.filter((o) => !o.deleted_at && o.status === 'completed').length,
    unpaid_orders_count: unpaidOrders.length,
    unpaid_balance_total: Math.round(unpaidBalance * 100) / 100,
    low_stock_count: lowStockCount,
    trend,
  };
}

export type ProductTallyScope = 'active' | 'today' | 'all';

export interface ProductTallyVariant {
  variantName: string;
  qty: number;
  sales: number;
}

export interface ProductTallyRow {
  key: string;
  productName: string;
  totalQty: number;
  orderCount: number;
  totalSales: number;
  variants: ProductTallyVariant[];
}

export interface ProductTallySummary {
  rows: ProductTallyRow[];
  totalUnits: number;
  uniqueProducts: number;
  matchingOrders: number;
}

export function computeProductTally(
  orders: Order[],
  orderItems: OrderItem[],
  scope: ProductTallyScope = 'active',
): ProductTallySummary {
  const today = todayIsoDate();

  const matchingOrderIds = new Set<string>();
  for (const order of orders) {
    if (order.deleted_at || order.status === 'cancelled') continue;
    if (scope === 'active' && order.status === 'completed') continue;
    if (scope === 'today') {
      const orderDay = (order.requested_date || order.created_at || '').slice(0, 10);
      if (orderDay !== today) continue;
    }
    matchingOrderIds.add(order.id);
  }

  const productMap = new Map<
    string,
    {
      key: string;
      productName: string;
      totalQty: number;
      orderIds: Set<string>;
      totalSales: number;
      variants: Map<string, ProductTallyVariant>;
    }
  >();

  let totalUnits = 0;

  for (const item of orderItems) {
    if (item.deleted_at || !matchingOrderIds.has(item.order_id)) continue;
    const qty = Math.max(0, safeNum(item.quantity));
    if (qty <= 0) continue;

    const rawName = (item.product_name_snapshot || 'Unnamed Product').trim() || 'Unnamed Product';
    const key = rawName.toLowerCase();
    const rawVariant = (item.variant_name_snapshot || 'Regular').trim() || 'Regular';
    const variantKey = rawVariant.toLowerCase();
    const lineSales = safeNum(item.line_total) || safeNum(item.unit_price) * qty;

    let entry = productMap.get(key);
    if (!entry) {
      entry = {
        key,
        productName: rawName,
        totalQty: 0,
        orderIds: new Set<string>(),
        totalSales: 0,
        variants: new Map<string, ProductTallyVariant>(),
      };
      productMap.set(key, entry);
    }

    entry.totalQty += qty;
    entry.orderIds.add(item.order_id);
    entry.totalSales += lineSales;
    totalUnits += qty;

    const existingVar = entry.variants.get(variantKey);
    if (existingVar) {
      existingVar.qty += qty;
      existingVar.sales = Math.round((existingVar.sales + lineSales) * 100) / 100;
    } else {
      entry.variants.set(variantKey, {
        variantName: rawVariant,
        qty,
        sales: Math.round(lineSales * 100) / 100,
      });
    }
  }

  const rows: ProductTallyRow[] = Array.from(productMap.values())
    .map((entry) => ({
      key: entry.key,
      productName: entry.productName,
      totalQty: entry.totalQty,
      orderCount: entry.orderIds.size,
      totalSales: Math.round(entry.totalSales * 100) / 100,
      variants: Array.from(entry.variants.values()).sort(
        (a, b) => b.qty - a.qty || a.variantName.localeCompare(b.variantName),
      ),
    }))
    .sort((a, b) => b.totalQty - a.totalQty || a.productName.localeCompare(b.productName));

  return {
    rows,
    totalUnits,
    uniqueProducts: rows.length,
    matchingOrders: matchingOrderIds.size,
  };
}
