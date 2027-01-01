import Dexie, { type Table } from 'dexie';
import type { LocalDatabase, PushResultItem } from './types';
import {
  clearQuotaError,
  initWebStoragePersistence,
  recordQuotaError,
  sanitizeOutboxPayload,
} from './storageHealth';
import type {
  BaseRecord,
  OutboxMutation,
  PendingUpload,
  SyncEntityName,
} from '@/types/models';

const MAX_ATTEMPTS = 5;

class ZoiWebDatabase extends Dexie {
  customers!: Table<BaseRecord, string>;
  products!: Table<BaseRecord, string>;
  product_variants!: Table<BaseRecord, string>;
  orders!: Table<BaseRecord, string>;
  order_items!: Table<BaseRecord, string>;
  order_fulfillment_steps!: Table<BaseRecord, string>;
  payments!: Table<BaseRecord, string>;
  expenses!: Table<BaseRecord, string>;
  inventory_items!: Table<BaseRecord, string>;
  sync_outbox!: Table<OutboxMutation, string>;
  pending_uploads!: Table<PendingUpload, string>;
  sync_meta!: Table<{ key: string; value: string }, string>;

  constructor() {
    super('patisserie_de_zoi_offline_v1');

    this.version(1).stores({
      customers: 'id, updated_at, deleted_at',
      products: 'id, updated_at, deleted_at',
      product_variants: 'id, updated_at, deleted_at',
      orders: 'id, updated_at, deleted_at',
      order_items: 'id, updated_at, deleted_at',
      order_fulfillment_steps: 'id, updated_at, deleted_at',
      payments: 'id, updated_at, deleted_at',
      expenses: 'id, updated_at, deleted_at',
      inventory_items: 'id, updated_at, deleted_at',
      sync_outbox: 'idempotency_key, entity, record_id, created_at',
      pending_uploads: 'id, entity, record_id, created_at',
      sync_meta: 'key',
    });
  }
}

let dbInstance: ZoiWebDatabase | null = null;

function getDb(): ZoiWebDatabase {
  if (!dbInstance) {
    dbInstance = new ZoiWebDatabase();
  }
  return dbInstance;
}

function tableFor(db: ZoiWebDatabase, entity: SyncEntityName): Table<BaseRecord, string> {
  return db[entity];
}

function isQuotaError(err: unknown): boolean {
  const name = (err as any)?.name || '';
  const msg = String((err as any)?.message || '');
  return name === 'QuotaExceededError' || msg.toLowerCase().includes('quota');
}

async function evictSyncedImagePreviews(): Promise<void> {
  const db = getDb();
  for (const entity of ['products', 'expenses'] as const) {
    const field = entity === 'products' ? 'image_url' : 'receipt_url';
    const localField = entity === 'products' ? 'local_image_uri' : 'local_receipt_uri';
    const rows = await tableFor(db, entity).toArray();
    const trimmed: BaseRecord[] = [];
    for (const row of rows as Array<Record<string, any>>) {
      if (row._pending === false && row[field] && typeof row[localField] === 'string' && row[localField].startsWith('data:')) {
        const next = { ...row };
        delete next[localField];
        trimmed.push(next as BaseRecord);
      }
    }
    if (trimmed.length > 0) {
      await tableFor(db, entity).bulkPut(trimmed);
    }
  }
}

async function runWithQuotaRecovery<T>(fn: () => Promise<T>): Promise<T> {
  try {
    const res = await fn();
    clearQuotaError();
    return res;
  } catch (err) {
    if (!isQuotaError(err)) throw err;
    try {
      await evictSyncedImagePreviews();
      const retried = await fn();
      clearQuotaError();
      return retried;
    } catch (retryErr: any) {
      recordQuotaError(
        'Device storage is nearly full. Pending writes are kept safely—sync now or clear Safari cache.',
      );
      throw retryErr;
    }
  }
}

export const webDb: LocalDatabase = {
  async init() {
    await getDb().open();
    initWebStoragePersistence().catch(() => {});
  },

  async list<T extends BaseRecord>(entity: SyncEntityName): Promise<T[]> {
    const rows = await tableFor(getDb(), entity).toArray();
    return rows.filter((row) => !row.deleted_at) as T[];
  },

  async getById<T extends BaseRecord>(entity: SyncEntityName, id: string): Promise<T | null> {
    const row = await tableFor(getDb(), entity).get(id);
    if (!row || row.deleted_at) return null;
    return row as T;
  },

  async put<T extends BaseRecord>(entity: SyncEntityName, record: T): Promise<void> {
    await runWithQuotaRecovery(() => tableFor(getDb(), entity).put(record));
  },

  async bulkPut<T extends BaseRecord>(entity: SyncEntityName, records: T[]): Promise<void> {
    if (records.length === 0) return;
    await runWithQuotaRecovery(() => tableFor(getDb(), entity).bulkPut(records));
  },

  async applyServerChanges(changes): Promise<void> {
    const db = getDb();
    const entities = Object.keys(changes) as SyncEntityName[];
    for (const entity of entities) {
      const records = changes[entity];
      if (!records || records.length === 0) continue;

      // Batch-fetch all existing local rows in ONE IndexedDB read instead of N sequential gets
      const table = tableFor(db, entity);
      const existingList = await table.bulkGet(records.map((r) => r.id));
      const merged: BaseRecord[] = [];

      for (let i = 0; i < records.length; i++) {
        const r = records[i];
        const existing = existingList[i] as Record<string, any> | undefined;
        const incoming = r as Record<string, any>;

        // Never overwrite unsynced or newer local edits with stale server data
        if (existing?._pending === true) continue;
        if (existing?.updated_at && incoming.updated_at) {
          const localTs = new Date(existing.updated_at).getTime();
          const serverTs = new Date(incoming.updated_at).getTime();
          if (Number.isFinite(localTs) && Number.isFinite(serverTs) && localTs > serverTs) {
            continue;
          }
        }

        merged.push({
          ...r,
          ...(existing?.local_image_uri && !incoming.image_url
            ? { local_image_uri: existing.local_image_uri }
            : {}),
          ...(existing?.local_receipt_uri && !incoming.receipt_url
            ? { local_receipt_uri: existing.local_receipt_uri }
            : {}),
          _pending: false,
        } as BaseRecord);
      }
      if (merged.length > 0) {
        await table.bulkPut(merged);
      }
    }
  },

  async enqueueMutation(mutation): Promise<void> {
    const cleanData = sanitizeOutboxPayload(mutation.data);
    await runWithQuotaRecovery(() =>
      getDb().sync_outbox.put({
        ...mutation,
        data: cleanData,
        status: 'pending',
        attempts: 0,
        next_retry_at: 0,
        last_error: null,
        created_at: Date.now(),
      }),
    );
  },

  async getPendingMutations(): Promise<OutboxMutation[]> {
    const now = Date.now();
    const all = await getDb().sync_outbox.orderBy('created_at').toArray();
    return all.filter((m) => m.attempts < MAX_ATTEMPTS && m.next_retry_at <= now);
  },

  async getPendingMutationCount(): Promise<number> {
    return getDb().sync_outbox.count();
  },

  async getFailedCount(): Promise<number> {
    const db = getDb();
    const [muts, ups] = await Promise.all([
      db.sync_outbox.filter((m) => m.attempts >= MAX_ATTEMPTS).count(),
      db.pending_uploads.filter((u) => u.attempts >= MAX_ATTEMPTS).count(),
    ]);
    return muts + ups;
  },

  async getFailedItems(): Promise<Array<{ id: string; entity: string; error: string }>> {
    const db = getDb();
    const [muts, ups] = await Promise.all([
      db.sync_outbox.filter((m) => m.attempts >= MAX_ATTEMPTS).toArray(),
      db.pending_uploads.filter((u) => u.attempts >= MAX_ATTEMPTS).toArray(),
    ]);
    return [
      ...muts.map((m) => ({
        id: m.idempotency_key,
        entity: m.entity,
        error: m.last_error || 'Failed after multiple retries.',
      })),
      ...ups.map((u) => ({
        id: u.id,
        entity: `${u.entity} image`,
        error: u.last_error || 'Image upload failed after multiple retries.',
      })),
    ];
  },

  async retryFailed(): Promise<void> {
    const db = getDb();
    const [muts, ups] = await Promise.all([
      db.sync_outbox.filter((m) => m.attempts > 0 || m.next_retry_at > 0).toArray(),
      db.pending_uploads.filter((u) => u.attempts > 0 || u.next_retry_at > 0).toArray(),
    ]);
    for (const m of muts) {
      await db.sync_outbox.put({ ...m, status: 'pending', attempts: 0, next_retry_at: 0, last_error: null });
    }
    for (const u of ups) {
      await db.pending_uploads.put({ ...u, attempts: 0, next_retry_at: 0, last_error: null });
    }
  },

  async discardFailed(): Promise<void> {
    const db = getDb();
    const [muts, ups] = await Promise.all([
      db.sync_outbox.filter((m) => m.attempts >= MAX_ATTEMPTS).toArray(),
      db.pending_uploads.filter((u) => u.attempts >= MAX_ATTEMPTS).toArray(),
    ]);
    if (muts.length > 0) {
      await db.sync_outbox.bulkDelete(muts.map((m) => m.idempotency_key));
    }
    if (ups.length > 0) {
      await db.pending_uploads.bulkDelete(ups.map((u) => u.id));
    }
  },

  async markMutationsSyncing(keys: string[]): Promise<void> {
    if (keys.length === 0) return;
    const db = getDb();
    const existing = await db.sync_outbox.bulkGet(keys);
    const updates = existing
      .filter((m): m is OutboxMutation => Boolean(m))
      .map((m) => ({ ...m, status: 'syncing' as const }));
    if (updates.length > 0) {
      await db.sync_outbox.bulkPut(updates);
    }
  },

  async resetMutationsPending(keys: string[]): Promise<void> {
    if (keys.length === 0) return;
    const db = getDb();
    const existing = await db.sync_outbox.bulkGet(keys);
    const updates = existing
      .filter((m): m is OutboxMutation => Boolean(m) && m!.status === 'syncing')
      .map((m) => ({ ...m, status: 'pending' as const }));
    if (updates.length > 0) {
      await db.sync_outbox.bulkPut(updates);
    }
  },

  async applyPushResults(results: PushResultItem[]): Promise<void> {
    if (results.length === 0) return;
    const db = getDb();
    const keysToDelete: string[] = [];
    const failedResults: PushResultItem[] = [];
    const recordsByEntity = new Map<SyncEntityName, Record<string, any>[]>();

    for (const result of results) {
      if (
        result.status === 'accepted' ||
        result.status === 'duplicate' ||
        result.status === 'conflict_server_wins'
      ) {
        if (result.server_record) {
          const list = recordsByEntity.get(result.entity);
          if (list) list.push(result.server_record);
          else recordsByEntity.set(result.entity, [result.server_record]);
        }
        if (result.idempotency_key) keysToDelete.push(result.idempotency_key);
      } else if (result.idempotency_key) {
        failedResults.push(result);
      }
    }

    // Batch-merge accepted records preserving local offline image/receipt URIs
    for (const [entity, serverRecords] of recordsByEntity.entries()) {
      const table = tableFor(db, entity);
      const existingList = await table.bulkGet(serverRecords.map((r) => r.id));
      const merged = serverRecords.map((sr, i) => {
        const existing = existingList[i] as Record<string, any> | undefined;
        return {
          ...sr,
          ...(existing?.local_image_uri ? { local_image_uri: existing.local_image_uri } : {}),
          ...(existing?.local_receipt_uri ? { local_receipt_uri: existing.local_receipt_uri } : {}),
          _pending: false,
        } as BaseRecord;
      });
      await table.bulkPut(merged);
    }

    if (keysToDelete.length > 0) {
      await db.sync_outbox.bulkDelete(keysToDelete);
    }

    if (failedResults.length > 0) {
      const existingOutbox = await db.sync_outbox.bulkGet(
        failedResults.map((r) => r.idempotency_key),
      );
      const failedUpdates: OutboxMutation[] = [];
      for (let i = 0; i < failedResults.length; i++) {
        const current = existingOutbox[i];
        if (!current) continue;
        const attempts = current.attempts + 1;
        const backoffMs = Math.min(60_000 * 5, Math.pow(2, attempts) * 2000);
        failedUpdates.push({
          ...current,
          status: attempts >= MAX_ATTEMPTS ? 'failed' : 'pending',
          attempts,
          next_retry_at: Date.now() + backoffMs,
          last_error: failedResults[i].message || 'Server rejected mutation.',
        });
      }
      if (failedUpdates.length > 0) {
        await db.sync_outbox.bulkPut(failedUpdates);
      }
    }
  },

  async markMutationDone(idempotencyKey: string): Promise<void> {
    await getDb().sync_outbox.delete(idempotencyKey);
  },

  async recordMutationFailure(idempotencyKey: string, errorMessage: string): Promise<void> {
    const db = getDb();
    const existing = await db.sync_outbox.get(idempotencyKey);
    if (!existing) return;
    const attempts = existing.attempts + 1;
    const backoffMs = Math.min(60_000 * 5, Math.pow(2, attempts) * 2000);
    await db.sync_outbox.put({
      ...existing,
      attempts,
      next_retry_at: Date.now() + backoffMs,
      last_error: errorMessage,
    });
  },

  async patchOutboxRecordField(entity, recordId, field, value): Promise<void> {
    const db = getDb();
    const items = await db.sync_outbox
      .where('record_id')
      .equals(recordId)
      .filter((m) => m.entity === entity)
      .toArray();
    for (const item of items) {
      await db.sync_outbox.put({
        ...item,
        data: { ...item.data, [field]: value },
      });
    }
  },

  async enqueueUpload(upload): Promise<void> {
    await runWithQuotaRecovery(() =>
      getDb().pending_uploads.put({
        ...upload,
        attempts: 0,
        next_retry_at: 0,
        created_at: Date.now(),
      }),
    );
  },

  async getPendingUploads(): Promise<PendingUpload[]> {
    const now = Date.now();
    const all = await getDb().pending_uploads.orderBy('created_at').toArray();
    return all.filter((u) => u.attempts < MAX_ATTEMPTS && u.next_retry_at <= now);
  },

  async getPendingUploadCount(): Promise<number> {
    return getDb().pending_uploads.count();
  },

  async removeUpload(id: string): Promise<void> {
    await getDb().pending_uploads.delete(id);
  },

  async recordUploadFailure(id: string, errorMessage?: string): Promise<void> {
    const db = getDb();
    const existing = await db.pending_uploads.get(id);
    if (!existing) return;
    const attempts = existing.attempts + 1;
    const backoffMs = Math.min(60_000 * 5, Math.pow(2, attempts) * 2000);
    await db.pending_uploads.put({
      ...existing,
      attempts,
      next_retry_at: Date.now() + backoffMs,
      last_error: errorMessage || existing.last_error || 'Image upload failed.',
    });
  },

  async getMeta(key: string): Promise<string | null> {
    const row = await getDb().sync_meta.get(key);
    return row?.value ?? null;
  },

  async setMeta(key: string, value: string): Promise<void> {
    await getDb().sync_meta.put({ key, value });
  },

  async clearAllData(): Promise<void> {
    const db = getDb();
    await Promise.all([
      db.customers.clear(),
      db.products.clear(),
      db.product_variants.clear(),
      db.orders.clear(),
      db.order_items.clear(),
      db.order_fulfillment_steps.clear(),
      db.payments.clear(),
      db.expenses.clear(),
      db.inventory_items.clear(),
      db.sync_outbox.clear(),
      db.pending_uploads.clear(),
      db.sync_meta.clear(),
    ]);
  },
};
