import { localDb } from './localDb';
import { nowIso, todayIsoDate } from '@/theme';
import type {
  DashboardKpis,
  Expense,
  FulfillmentType,
  InventoryItem,
  Order,
  OrderFulfillmentStep,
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
  if (stepKey === 'payment_verified') return 'Payment';
  if (stepKey === 'delivered') return 'Delivered';
  if (stepKey === 'picked_up') return 'Picked Up';
  return fallback;
}

export function buildChecklistSteps(orderId: string, type: FulfillmentType): OrderFulfillmentStep[] {
  const ts = nowIso();
  const defs = [
    { step_key: 'payment_verified', label: 'Payment', sort_order: 1 },
    type === 'delivery'
      ? { step_key: 'delivered', label: 'Delivered', sort_order: 2 }
      : { step_key: 'picked_up', label: 'Picked Up', sort_order: 2 },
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

export function computeDashboardKpis(
  orders: Order[],
  expenses: Expense[],
  inventory: InventoryItem[],
): DashboardKpis {
  const today = todayIsoDate();
  const monthPrefix = today.slice(0, 7);

  const activeOrders = orders.filter((o) => o.status !== 'cancelled' && !o.deleted_at);

  const salesToday = activeOrders
    .filter((o) => (o.created_at ?? o.requested_date ?? '').slice(0, 10) === today)
    .reduce((sum, o) => sum + Number(o.total_amount || 0), 0);

  const salesMonth = activeOrders
    .filter((o) => (o.created_at ?? o.requested_date ?? '').slice(0, 7) === monthPrefix)
    .reduce((sum, o) => sum + Number(o.total_amount || 0), 0);

  const activeExpenses = expenses.filter((e) => !e.deleted_at);
  const expensesToday = activeExpenses
    .filter((e) => (e.expense_date ?? '').slice(0, 10) === today)
    .reduce((sum, e) => sum + Number(e.amount || 0), 0);
  const expensesMonth = activeExpenses
    .filter((e) => (e.expense_date ?? '').slice(0, 7) === monthPrefix)
    .reduce((sum, e) => sum + Number(e.amount || 0), 0);

  const unpaidOrders = activeOrders.filter(
    (o) => Number(o.total_amount || 0) - Number(o.amount_paid || 0) > 0.005,
  );
  const unpaidBalance = unpaidOrders.reduce(
    (sum, o) => sum + Math.max(0, Number(o.total_amount || 0) - Number(o.amount_paid || 0)),
    0,
  );

  const lowStockCount = inventory.filter(
    (i) => !i.deleted_at && Number(i.current_stock || 0) <= Number(i.reorder_level || 0),
  ).length;

  const trend: DashboardKpis['trend'] = [];
  for (let i = 13; i >= 0; i--) {
    const d = new Date();
    d.setDate(d.getDate() - i);
    const key = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    const label = d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
    const dayOrders = activeOrders.filter((o) => (o.created_at ?? o.requested_date ?? '').slice(0, 10) === key);
    trend.push({
      date: key,
      label,
      sales: dayOrders.reduce((s, o) => s + Number(o.total_amount || 0), 0),
      orders: dayOrders.length,
    });
  }

  return {
    sales_today: Math.round(salesToday * 100) / 100,
    sales_this_month: Math.round(salesMonth * 100) / 100,
    expenses_today: Math.round(expensesToday * 100) / 100,
    expenses_this_month: Math.round(expensesMonth * 100) / 100,
    net_profit_this_month: Math.round((salesMonth - expensesMonth) * 100) / 100,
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
