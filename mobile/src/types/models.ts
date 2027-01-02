export type SyncEntityName =
  | 'customers'
  | 'products'
  | 'product_variants'
  | 'orders'
  | 'order_items'
  | 'order_fulfillment_steps'
  | 'payments'
  | 'expenses'
  | 'inventory_items';

export type FulfillmentType = 'pickup' | 'delivery';
export type OrderStatus = 'draft' | 'pending' | 'confirmed' | 'in_progress' | 'completed' | 'cancelled';
export type PaymentStatus = 'unpaid' | 'partially_paid' | 'fully_paid' | 'partially_refunded' | 'refunded';
export type PaymentMethod = 'cash' | 'gcash' | 'maya' | 'bank_transfer' | 'card' | 'other';
export type PaymentType = 'down_payment' | 'payment' | 'refund';

export interface BaseRecord {
  id: string;
  created_at?: string;
  updated_at: string;
  deleted_at?: string | null;
  _pending?: boolean;
}

export interface AuthUser {
  id: string;
  name: string;
  email: string;
  phone?: string | null;
}

export interface Customer extends BaseRecord {
  name: string;
  phone?: string | null;
  email?: string | null;
  address?: string | null;
  notes?: string | null;
}

export const PRODUCT_CATEGORIES = [
  'Cakes',
  'Cupcakes',
  'Cookies',
  'Pasta Trays',
  'Pastries',
  'Beverages',
  'Other',
] as const;

export type ProductCategory = (typeof PRODUCT_CATEGORIES)[number];

export interface Product extends BaseRecord {
  name: string;
  slug?: string;
  category?: string | null;
  description?: string | null;
  cost_price?: number | string | null;
  image_url?: string | null;
  local_image_uri?: string | null;
  is_available: boolean;
  is_archived: boolean;
}

export interface ProductVariant extends BaseRecord {
  product_id: string;
  name: string;
  price: number | string;
  is_available: boolean;
  sort_order: number;
}

export interface Order extends BaseRecord {
  order_reference: string;
  customer_id: string;
  created_by?: string | null;
  fulfillment_type: FulfillmentType;
  requested_date: string;
  requested_time?: string | null;
  status: OrderStatus;
  payment_status: PaymentStatus;
  fulfillment_status: string;
  subtotal_amount: number | string;
  discount_amount: number | string;
  discount_reason?: string | null;
  delivery_fee: number | string;
  total_amount: number | string;
  amount_paid: number | string;
  special_instructions?: string | null;
  recipient_name?: string | null;
  recipient_phone?: string | null;
  delivery_address?: string | null;
  confirmed_at?: string | null;
  cancelled_at?: string | null;
  cancellation_reason?: string | null;
  completed_at?: string | null;
}

export interface OrderItem extends BaseRecord {
  order_id: string;
  product_id?: string | null;
  product_variant_id?: string | null;
  product_name_snapshot: string;
  variant_name_snapshot: string;
  unit_price: number | string;
  quantity: number;
  line_total: number | string;
  special_instructions?: string | null;
}

export interface OrderFulfillmentStep extends BaseRecord {
  order_id: string;
  step_key: string;
  label: string;
  sort_order: number;
  is_completed: boolean;
  completed_by?: string | null;
  completed_at?: string | null;
}

export interface Payment extends BaseRecord {
  order_id: string;
  payment_type: PaymentType;
  amount: number | string;
  payment_method: PaymentMethod;
  reference_number?: string | null;
  proof_url?: string | null;
  idempotency_key?: string | null;
  paid_at: string;
  status: 'posted' | 'voided';
  notes?: string | null;
}

export interface Expense extends BaseRecord {
  category: string;
  description: string;
  amount: number | string;
  expense_date: string;
  payment_method: string;
  receipt_url?: string | null;
  local_receipt_uri?: string | null;
  notes?: string | null;
}

export interface InventoryItem extends BaseRecord {
  name: string;
  unit: string;
  current_stock: number | string;
  reorder_level: number | string;
  unit_cost: number | string;
  notes?: string | null;
}

export type OutboxStatus = 'pending' | 'syncing' | 'synced' | 'failed';

export interface OutboxMutation {
  idempotency_key: string;
  entity: SyncEntityName;
  action: 'create' | 'update' | 'delete';
  record_id: string;
  data: Record<string, any>;
  updated_at: string;
  status?: OutboxStatus;
  attempts: number;
  next_retry_at: number;
  last_error?: string | null;
  created_at: number;
}

export interface PendingUpload {
  id: string;
  entity: 'products' | 'payments' | 'expenses';
  record_id: string;
  field: 'image_url' | 'proof_url' | 'receipt_url';
  folder: 'products' | 'payments' | 'expenses';
  file_name: string;
  mime_type: string;
  /** Web/PWA: Blob stored directly inside IndexedDB */
  blob?: Blob | null;
  /** Native: file:// URI persisted inside FileSystem.documentDirectory */
  local_uri?: string | null;
  attempts: number;
  next_retry_at: number;
  last_error?: string | null;
  created_at: number;
}

export interface DashboardKpis {
  sales_today: number;
  sales_this_week: number;
  sales_this_month: number;
  sales_all_time: number;
  orders_this_week: number;
  expenses_today: number;
  expenses_this_week: number;
  expenses_this_month: number;
  expenses_all_time: number;
  net_profit_this_week: number;
  net_profit_this_month: number;
  net_profit_all_time: number;
  total_orders: number;
  pending_orders: number;
  in_progress_orders: number;
  completed_orders: number;
  unpaid_orders_count: number;
  unpaid_balance_total: number;
  low_stock_count: number;
  trend: Array<{ date: string; label: string; sales: number; orders: number }>;
}

export type SyncStatus = 'idle' | 'syncing' | 'waking' | 'offline' | 'failed' | 'error';
