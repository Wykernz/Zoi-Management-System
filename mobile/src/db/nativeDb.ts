import * as SQLite from 'expo-sqlite';
import * as FileSystem from 'expo-file-system';
import type { LocalDatabase, PushResultItem } from './types';
import { sanitizeOutboxPayload } from './storageHealth';
import type {
  BaseRecord,
  OutboxMutation,
  PendingUpload,
  SyncEntityName,
} from '@/types/models';

const MAX_ATTEMPTS = 5;
const SCHEMA_VERSION = 1;

const DOMAIN_TABLES: SyncEntityName[] = [
  'customers',
  'products',
  'product_variants',
  'orders',
  'order_items',
  'order_fulfillment_steps',
  'payments',
  'expenses',
  'inventory_items',
];

let sqlitePromise: Promise<SQLite.SQLiteDatabase> | null = null;
const uploadErrors = new Map<string, string>();

async function getDb(): Promise<SQLite.SQLiteDatabase> {
  if (!sqlitePromise) {
    sqlitePromise = (async () => {
      const db = await SQLite.openDatabaseAsync('patisserie_de_zoi.db');
      await db.execAsync('PRAGMA journal_mode = WAL;');

      const versionRow = await db.getFirstAsync<{ user_version: number }>('PRAGMA user_version;');
      const currentVersion = versionRow?.user_version ?? 0;

      if (currentVersion < SCHEMA_VERSION) {
        await db.execAsync(`
          CREATE TABLE IF NOT EXISTS records (
            entity TEXT NOT NULL,
            id TEXT NOT NULL,
            payload TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            deleted_at TEXT,
            PRIMARY KEY (entity, id)
          );
          CREATE INDEX IF NOT EXISTS idx_records_entity_updated ON records (entity, updated_at);

          CREATE TABLE IF NOT EXISTS sync_outbox (
            idempotency_key TEXT PRIMARY KEY,
            entity TEXT NOT NULL,
            action TEXT NOT NULL,
            record_id TEXT NOT NULL,
            data TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            attempts INTEGER NOT NULL DEFAULT 0,
            next_retry_at INTEGER NOT NULL DEFAULT 0,
            last_error TEXT,
            created_at INTEGER NOT NULL
          );

          CREATE TABLE IF NOT EXISTS pending_uploads (
            id TEXT PRIMARY KEY,
            entity TEXT NOT NULL,
            record_id TEXT NOT NULL,
            field TEXT NOT NULL,
            folder TEXT NOT NULL,
            file_name TEXT NOT NULL,
            mime_type TEXT NOT NULL,
            local_uri TEXT,
            attempts INTEGER NOT NULL DEFAULT 0,
            next_retry_at INTEGER NOT NULL DEFAULT 0,
            created_at INTEGER NOT NULL
          );

          CREATE TABLE IF NOT EXISTS sync_meta (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL
          );

          PRAGMA user_version = ${SCHEMA_VERSION};
        `);
      }

      return db;
    })();
  }
  return sqlitePromise;
}

export const nativeDb: LocalDatabase = {
  async init() {
    await getDb();
  },

  async list<T extends BaseRecord>(entity: SyncEntityName): Promise<T[]> {
    const db = await getDb();
    const rows = await db.getAllAsync<{ payload: string }>(
      'SELECT payload FROM records WHERE entity = ? AND deleted_at IS NULL ORDER BY updated_at DESC',
      [entity],
    );
    return rows.map((r) => JSON.parse(r.payload) as T);
  },

  async getById<T extends BaseRecord>(entity: SyncEntityName, id: string): Promise<T | null> {
    const db = await getDb();
    const row = await db.getFirstAsync<{ payload: string }>(
      'SELECT payload FROM records WHERE entity = ? AND id = ? AND deleted_at IS NULL',
      [entity, id],
    );
    return row ? (JSON.parse(row.payload) as T) : null;
  },

  async put<T extends BaseRecord>(entity: SyncEntityName, record: T): Promise<void> {
    const db = await getDb();
    await db.runAsync(
      `INSERT INTO records (entity, id, payload, updated_at, deleted_at)
       VALUES (?, ?, ?, ?, ?)
       ON CONFLICT(entity, id) DO UPDATE SET
         payload = excluded.payload,
         updated_at = excluded.updated_at,
         deleted_at = excluded.deleted_at`,
      [entity, record.id, JSON.stringify(record), record.updated_at, record.deleted_at ?? null],
    );
  },

  async bulkPut<T extends BaseRecord>(entity: SyncEntityName, records: T[]): Promise<void> {
    if (records.length === 0) return;
    const db = await getDb();
    await db.withTransactionAsync(async () => {
      for (const record of records) {
        await db.runAsync(
          `INSERT INTO records (entity, id, payload, updated_at, deleted_at)
           VALUES (?, ?, ?, ?, ?)
           ON CONFLICT(entity, id) DO UPDATE SET
             payload = excluded.payload,
             updated_at = excluded.updated_at,
             deleted_at = excluded.deleted_at`,
          [entity, record.id, JSON.stringify(record), record.updated_at, record.deleted_at ?? null],
        );
      }
    });
  },

  async applyServerChanges(changes): Promise<void> {
    const db = await getDb();
    await db.withTransactionAsync(async () => {
      for (const entity of DOMAIN_TABLES) {
        const records = changes[entity];
        if (!records || records.length === 0) continue;

        // Batch-preload existing rows for this entity in chunks of 200 (eliminates N+1 SELECTs)
        const existingMap = new Map<string, Record<string, any>>();
        for (let i = 0; i < records.length; i += 200) {
          const chunkIds = records.slice(i, i + 200).map((r) => r.id);
          const placeholders = chunkIds.map(() => '?').join(',');
          const rows = await db.getAllAsync<{ id: string; payload: string }>(
            `SELECT id, payload FROM records WHERE entity = ? AND id IN (${placeholders})`,
            [entity, ...chunkIds],
          );
          for (const row of rows) {
            existingMap.set(row.id, JSON.parse(row.payload));
          }
        }

        for (const r of records) {
          const existing = existingMap.get(r.id) ?? null;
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

          const cleaned = {
            ...r,
            ...(existing?.local_image_uri && !incoming.image_url
              ? { local_image_uri: existing.local_image_uri }
              : {}),
            ...(existing?.local_receipt_uri && !incoming.receipt_url
              ? { local_receipt_uri: existing.local_receipt_uri }
              : {}),
            _pending: false,
          };
          await db.runAsync(
            `INSERT INTO records (entity, id, payload, updated_at, deleted_at)
             VALUES (?, ?, ?, ?, ?)
             ON CONFLICT(entity, id) DO UPDATE SET
               payload = excluded.payload,
               updated_at = excluded.updated_at,
               deleted_at = excluded.deleted_at`,
            [entity, cleaned.id, JSON.stringify(cleaned), cleaned.updated_at, cleaned.deleted_at ?? null],
          );
        }
      }
    });
  },

  async enqueueMutation(mutation): Promise<void> {
    const db = await getDb();
    const cleanData = sanitizeOutboxPayload(mutation.data);
    await db.runAsync(
      `INSERT OR REPLACE INTO sync_outbox
       (idempotency_key, entity, action, record_id, data, updated_at, attempts, next_retry_at, last_error, created_at)
       VALUES (?, ?, ?, ?, ?, ?, 0, 0, NULL, ?)`,
      [
        mutation.idempotency_key,
        mutation.entity,
        mutation.action,
        mutation.record_id,
        JSON.stringify(cleanData),
        mutation.updated_at,
        Date.now(),
      ],
    );
  },

  async getPendingMutations(): Promise<OutboxMutation[]> {
    const db = await getDb();
    const now = Date.now();
    const rows = await db.getAllAsync<any>(
      'SELECT * FROM sync_outbox WHERE attempts < ? AND next_retry_at <= ? ORDER BY created_at ASC',
      [MAX_ATTEMPTS, now],
    );
    return rows.map((r) => ({ ...r, data: JSON.parse(r.data) }));
  },

  async getPendingMutationCount(): Promise<number> {
    const db = await getDb();
    const row = await db.getFirstAsync<{ cnt: number }>('SELECT COUNT(*) as cnt FROM sync_outbox');
    return row?.cnt ?? 0;
  },

  async getFailedCount(): Promise<number> {
    const db = await getDb();
    const [m, u] = await Promise.all([
      db.getFirstAsync<{ cnt: number }>('SELECT COUNT(*) as cnt FROM sync_outbox WHERE attempts >= ?', [MAX_ATTEMPTS]),
      db.getFirstAsync<{ cnt: number }>('SELECT COUNT(*) as cnt FROM pending_uploads WHERE attempts >= ?', [MAX_ATTEMPTS]),
    ]);
    return (m?.cnt ?? 0) + (u?.cnt ?? 0);
  },

  async getFailedItems(): Promise<Array<{ id: string; entity: string; error: string }>> {
    const db = await getDb();
    const [muts, ups] = await Promise.all([
      db.getAllAsync<{ idempotency_key: string; entity: string; last_error: string | null }>(
        'SELECT idempotency_key, entity, last_error FROM sync_outbox WHERE attempts >= ?',
        [MAX_ATTEMPTS],
      ),
      db.getAllAsync<{ id: string; entity: string }>(
        'SELECT id, entity FROM pending_uploads WHERE attempts >= ?',
        [MAX_ATTEMPTS],
      ),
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
        error: uploadErrors.get(u.id) || 'Image upload failed after multiple retries.',
      })),
    ];
  },

  async retryFailed(): Promise<void> {
    const db = await getDb();
    uploadErrors.clear();
    await db.runAsync('UPDATE sync_outbox SET attempts = 0, next_retry_at = 0, last_error = NULL');
    await db.runAsync('UPDATE pending_uploads SET attempts = 0, next_retry_at = 0');
  },

  async discardFailed(): Promise<void> {
    const db = await getDb();
    uploadErrors.clear();
    await db.runAsync('DELETE FROM sync_outbox WHERE attempts >= ?', [MAX_ATTEMPTS]);
    await db.runAsync('DELETE FROM pending_uploads WHERE attempts >= ?', [MAX_ATTEMPTS]);
  },

  async markMutationsSyncing(_keys: string[]): Promise<void> {
    // Keep SCHEMA_VERSION = 1 unchanged so existing on-device SQLite orders are never migrated/reset;
    // in-flight guard lives inside SyncManager while failed/pending state tracks retries via attempts.
  },

  async resetMutationsPending(_keys: string[]): Promise<void> {
    // Safe no-op on SQLite schema v1 (attempts/next_retry_at govern pending retry eligibility).
  },

  async applyPushResults(results: PushResultItem[]): Promise<void> {
    if (results.length === 0) return;
    const db = await getDb();

    await db.withTransactionAsync(async () => {
      for (const result of results) {
        if (
          result.status === 'accepted' ||
          result.status === 'duplicate' ||
          result.status === 'conflict_server_wins'
        ) {
          if (result.server_record) {
            const existingRow = await db.getFirstAsync<{ payload: string }>(
              'SELECT payload FROM records WHERE entity = ? AND id = ?',
              [result.entity, result.id],
            );
            const existing = existingRow ? (JSON.parse(existingRow.payload) as Record<string, any>) : null;
            const merged: Record<string, any> = {
              ...result.server_record,
              ...(existing?.local_image_uri ? { local_image_uri: existing.local_image_uri } : {}),
              ...(existing?.local_receipt_uri ? { local_receipt_uri: existing.local_receipt_uri } : {}),
              _pending: false,
            };
            await db.runAsync(
              `INSERT INTO records (entity, id, payload, updated_at, deleted_at)
               VALUES (?, ?, ?, ?, ?)
               ON CONFLICT(entity, id) DO UPDATE SET
                 payload = excluded.payload,
                 updated_at = excluded.updated_at,
                 deleted_at = excluded.deleted_at`,
              [
                result.entity,
                merged.id ?? result.id,
                JSON.stringify(merged),
                merged.updated_at ?? new Date().toISOString(),
                merged.deleted_at ?? null,
              ],
            );
          }
          await db.runAsync('DELETE FROM sync_outbox WHERE idempotency_key = ?', [
            result.idempotency_key,
          ]);
        } else if (result.idempotency_key) {
          const row = await db.getFirstAsync<{ attempts: number }>(
            'SELECT attempts FROM sync_outbox WHERE idempotency_key = ?',
            [result.idempotency_key],
          );
          if (row) {
            const attempts = row.attempts + 1;
            const backoffMs = Math.min(60_000 * 5, Math.pow(2, attempts) * 2000);
            await db.runAsync(
              'UPDATE sync_outbox SET attempts = ?, next_retry_at = ?, last_error = ? WHERE idempotency_key = ?',
              [
                attempts,
                Date.now() + backoffMs,
                result.message || 'Server rejected mutation.',
                result.idempotency_key,
              ],
            );
          }
        }
      }
    });
  },

  async markMutationDone(idempotencyKey: string): Promise<void> {
    const db = await getDb();
    await db.runAsync('DELETE FROM sync_outbox WHERE idempotency_key = ?', [idempotencyKey]);
  },

  async recordMutationFailure(idempotencyKey: string, errorMessage: string): Promise<void> {
    const db = await getDb();
    const row = await db.getFirstAsync<{ attempts: number }>(
      'SELECT attempts FROM sync_outbox WHERE idempotency_key = ?',
      [idempotencyKey],
    );
    if (!row) return;
    const attempts = row.attempts + 1;
    const backoffMs = Math.min(60_000 * 5, Math.pow(2, attempts) * 2000);
    await db.runAsync(
      'UPDATE sync_outbox SET attempts = ?, next_retry_at = ?, last_error = ? WHERE idempotency_key = ?',
      [attempts, Date.now() + backoffMs, errorMessage, idempotencyKey],
    );
  },

  async patchOutboxRecordField(entity, recordId, field, value): Promise<void> {
    const db = await getDb();
    const rows = await db.getAllAsync<{ idempotency_key: string; data: string }>(
      'SELECT idempotency_key, data FROM sync_outbox WHERE entity = ? AND record_id = ?',
      [entity, recordId],
    );
    for (const row of rows) {
      const parsed = JSON.parse(row.data);
      parsed[field] = value;
      await db.runAsync('UPDATE sync_outbox SET data = ? WHERE idempotency_key = ?', [
        JSON.stringify(parsed),
        row.idempotency_key,
      ]);
    }
  },

  async enqueueUpload(upload): Promise<void> {
    const db = await getDb();
    let persistedUri = upload.local_uri ?? null;

    if (persistedUri && FileSystem.documentDirectory) {
      try {
        const dest = `${FileSystem.documentDirectory}zoi_upload_${upload.id}_${upload.file_name}`;
        await FileSystem.copyAsync({ from: persistedUri, to: dest });
        persistedUri = dest;
      } catch {
        // Fallback to original URI if copy fails
      }
    }

    await db.runAsync(
      `INSERT OR REPLACE INTO pending_uploads
       (id, entity, record_id, field, folder, file_name, mime_type, local_uri, attempts, next_retry_at, created_at)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?)`,
      [
        upload.id,
        upload.entity,
        upload.record_id,
        upload.field,
        upload.folder,
        upload.file_name,
        upload.mime_type,
        persistedUri,
        Date.now(),
      ],
    );
  },

  async getPendingUploads(): Promise<PendingUpload[]> {
    const db = await getDb();
    const now = Date.now();
    return db.getAllAsync<PendingUpload>(
      'SELECT * FROM pending_uploads WHERE attempts < ? AND next_retry_at <= ? ORDER BY created_at ASC',
      [MAX_ATTEMPTS, now],
    );
  },

  async getPendingUploadCount(): Promise<number> {
    const db = await getDb();
    const row = await db.getFirstAsync<{ cnt: number }>('SELECT COUNT(*) as cnt FROM pending_uploads');
    return row?.cnt ?? 0;
  },

  async removeUpload(id: string): Promise<void> {
    const db = await getDb();
    const row = await db.getFirstAsync<{ local_uri: string | null }>(
      'SELECT local_uri FROM pending_uploads WHERE id = ?',
      [id],
    );
    await db.runAsync('DELETE FROM pending_uploads WHERE id = ?', [id]);
    if (row?.local_uri && FileSystem.documentDirectory && row.local_uri.startsWith(FileSystem.documentDirectory)) {
      FileSystem.deleteAsync(row.local_uri, { idempotent: true }).catch(() => {});
    }
  },

  async recordUploadFailure(id: string, errorMessage?: string): Promise<void> {
    const db = await getDb();
    if (errorMessage) {
      uploadErrors.set(id, errorMessage);
    }
    const row = await db.getFirstAsync<{ attempts: number }>(
      'SELECT attempts FROM pending_uploads WHERE id = ?',
      [id],
    );
    if (!row) return;
    const attempts = row.attempts + 1;
    const backoffMs = Math.min(60_000 * 5, Math.pow(2, attempts) * 2000);
    await db.runAsync('UPDATE pending_uploads SET attempts = ?, next_retry_at = ? WHERE id = ?', [
      attempts,
      Date.now() + backoffMs,
      id,
    ]);
  },

  async getMeta(key: string): Promise<string | null> {
    const db = await getDb();
    const row = await db.getFirstAsync<{ value: string }>('SELECT value FROM sync_meta WHERE key = ?', [key]);
    return row?.value ?? null;
  },

  async setMeta(key: string, value: string): Promise<void> {
    const db = await getDb();
    await db.runAsync(
      'INSERT INTO sync_meta (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value',
      [key, value],
    );
  },

  async clearAllData(): Promise<void> {
    const db = await getDb();
    await db.execAsync(`
      DELETE FROM records;
      DELETE FROM sync_outbox;
      DELETE FROM pending_uploads;
      DELETE FROM sync_meta;
    `);
  },
};
