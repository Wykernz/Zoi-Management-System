import { apiClient } from '@/api/client';
import { generateUuid, localDb } from '@/db';
import type { PendingUpload, SyncStatus } from '@/types/models';

const PUSH_BATCH_SIZE = 50;
const UPLOAD_CONCURRENCY = 2;

const ENTITY_PUSH_ORDER: Record<string, number> = {
  customers: 1,
  products: 2,
  product_variants: 3,
  orders: 4,
  order_items: 5,
  order_fulfillment_steps: 6,
  payments: 7,
  expenses: 8,
  inventory_items: 9,
};

export interface SyncSnapshot {
  status: SyncStatus;
  pendingCount: number;
  failedCount: number;
  lastSyncedAt: string | null;
  lastError: string | null;
  dataVersion: number;
}

type Listener = (snapshot: SyncSnapshot) => void;

export class SyncManager {
  private isRunning = false;
  private isUploadingMedia = false;
  private queuedFollowUpToken: string | null = null;
  private consecutiveFailures = 0;
  private debounceTimer: ReturnType<typeof setTimeout> | null = null;
  private retryTimer: ReturnType<typeof setTimeout> | null = null;
  private listeners = new Set<Listener>();
  private snapshot: SyncSnapshot = {
    status: 'idle',
    pendingCount: 0,
    failedCount: 0,
    lastSyncedAt: null,
    lastError: null,
    dataVersion: 0,
  };

  subscribe(listener: Listener): () => void {
    this.listeners.add(listener);
    listener(this.snapshot);
    return () => this.listeners.delete(listener);
  }

  private emit(partial: Partial<SyncSnapshot>) {
    this.snapshot = { ...this.snapshot, ...partial };
    this.listeners.forEach((fn) => fn(this.snapshot));
  }

  private clearRetryTimer() {
    if (this.retryTimer) {
      clearTimeout(this.retryTimer);
      this.retryTimer = null;
    }
  }

  private clearDebounceTimer() {
    if (this.debounceTimer) {
      clearTimeout(this.debounceTimer);
      this.debounceTimer = null;
    }
  }

  dispose() {
    this.queuedFollowUpToken = null;
    this.clearDebounceTimer();
    this.clearRetryTimer();
  }

  private computeBackoffMs(): number {
    const base = Math.min(300_000, 10_000 * Math.pow(2, this.consecutiveFailures));
    const jitter = Math.floor(Math.random() * base * 0.25);
    return base + jitter;
  }

  /**
   * Coalesces rapid local edits (e.g., checklist taps, multi-variant saves, or
   * NetInfo + AppState reconnect bursts) into a single batched network sync.
   */
  scheduleSync(token: string | null, delayMs = 450) {
    if (!token) return;
    if (this.isRunning) {
      this.queuedFollowUpToken = token;
      return;
    }
    this.clearDebounceTimer();
    this.debounceTimer = setTimeout(() => {
      this.debounceTimer = null;
      this.syncNow(token).catch(() => {});
    }, delayMs);
  }

  private scheduleRetry(token: string, delayMs?: number) {
    this.clearRetryTimer();
    const wait = delayMs ?? this.computeBackoffMs();
    this.retryTimer = setTimeout(() => {
      this.retryTimer = null;
      this.syncNow(token).catch(() => {});
    }, wait);
  }

  async refreshPendingCount() {
    const [mutCount, upCount, failedCount, lastPulled] = await Promise.all([
      localDb.getPendingMutationCount(),
      localDb.getPendingUploadCount(),
      localDb.getFailedCount(),
      localDb.getMeta('last_pulled_at'),
    ]);
    this.emit({
      pendingCount: mutCount + upCount,
      failedCount,
      lastSyncedAt: lastPulled,
      ...(failedCount > 0 && this.snapshot.status === 'idle' ? { status: 'failed' } : {}),
    });
  }

  notifyLocalChange() {
    this.emit({ dataVersion: this.snapshot.dataVersion + 1 });
    this.refreshPendingCount().catch(() => {});
  }

  /**
   * Re-enqueues any missing parent customer/order records that exist locally so
   * orphaned child mutations in the outbox can sync cleanly without 23503 errors.
   */
  private async healMissingParents(): Promise<void> {
    const pending = await localDb.getPendingMutations();
    const queuedCustomers = new Set(
      pending.filter((m) => m.entity === 'customers' && m.action !== 'delete').map((m) => m.record_id),
    );
    const queuedOrders = new Set(
      pending.filter((m) => m.entity === 'orders' && m.action !== 'delete').map((m) => m.record_id),
    );

    const neededCustomerIds = new Set<string>();
    const neededOrderIds = new Set<string>();

    for (const m of pending) {
      if (m.entity === 'orders' && m.action !== 'delete' && m.data?.customer_id) {
        const cid = String(m.data.customer_id);
        if (!queuedCustomers.has(cid)) neededCustomerIds.add(cid);
      }
      if (
        (m.entity === 'order_items' || m.entity === 'order_fulfillment_steps' || m.entity === 'payments') &&
        m.action !== 'delete' &&
        m.data?.order_id
      ) {
        const oid = String(m.data.order_id);
        if (!queuedOrders.has(oid)) neededOrderIds.add(oid);
      }
    }

    for (const oid of neededOrderIds) {
      const localOrder = await localDb.getById<any>('orders', oid);
      if (localOrder) {
        if (localOrder.customer_id && !queuedCustomers.has(String(localOrder.customer_id))) {
          neededCustomerIds.add(String(localOrder.customer_id));
        }
        await localDb.enqueueMutation({
          idempotency_key: generateUuid(),
          entity: 'orders',
          action: 'create',
          record_id: localOrder.id,
          updated_at: localOrder.updated_at || new Date().toISOString(),
          data: localOrder,
        });
        queuedOrders.add(localOrder.id);
      }
    }

    for (const cid of neededCustomerIds) {
      const localCustomer = await localDb.getById<any>('customers', cid);
      if (localCustomer) {
        await localDb.enqueueMutation({
          idempotency_key: generateUuid(),
          entity: 'customers',
          action: 'create',
          record_id: localCustomer.id,
          updated_at: localCustomer.updated_at || new Date().toISOString(),
          data: localCustomer,
        });
        queuedCustomers.add(localCustomer.id);
      }
    }
  }

  async retryFailed(token: string | null): Promise<void> {
    await localDb.retryFailed();
    await this.healMissingParents().catch(() => {});
    await this.refreshPendingCount();
    if (token) {
      await this.syncNow(token);
    }
  }

  /**
   * Runs fast JSON data sync FIRST (batched push + incremental delta pull),
   * then drains queued image uploads asynchronously in the background so heavy
   * media transfers never block orders, products, or status updates.
   */
  async syncNow(token: string | null): Promise<void> {
    if (!token) return;
    if (this.isRunning) {
      this.queuedFollowUpToken = token;
      return;
    }

    this.clearDebounceTimer();
    this.clearRetryTimer();
    this.isRunning = true;
    this.emit({ status: 'syncing', lastError: null });

    const wakingTimer = setTimeout(() => {
      if (this.isRunning) {
        this.emit({ status: 'waking' });
      }
    }, 4000);

    let inFlightKeys: string[] = [];

    try {
      // One-time automatic self-heal retry for previously exhausted outbox items (marked done only after sync succeeds)
      const autoRetryDone = await localDb.getMeta('auto_retry_v3').catch(() => null);
      const shouldMarkAutoRetryDone = autoRetryDone !== 'done';
      if (shouldMarkAutoRetryDone) {
        const currentFailed = await localDb.getFailedCount().catch(() => 0);
        if (currentFailed > 0) {
          await localDb.retryFailed().catch(() => {});
          await this.healMissingParents().catch(() => {});
        }
      }

      // 1. Push queued JSON outbox mutations in strict parent-before-child batches (idempotent + LWW)
      const pendingMutations = (await localDb.getPendingMutations()).sort((a, b) => {
        const orderA = ENTITY_PUSH_ORDER[a.entity] ?? 99;
        const orderB = ENTITY_PUSH_ORDER[b.entity] ?? 99;
        return orderA - orderB || a.created_at - b.created_at;
      });
      for (let i = 0; i < pendingMutations.length; i += PUSH_BATCH_SIZE) {
        const batch = pendingMutations.slice(i, i + PUSH_BATCH_SIZE);
        inFlightKeys = batch.map((m) => m.idempotency_key);
        await localDb.markMutationsSyncing(inFlightKeys);
        const pushRes = await apiClient.syncPush(
          token,
          batch.map((m) => ({
            idempotency_key: m.idempotency_key,
            entity: m.entity,
            action: m.action,
            id: m.record_id,
            updated_at: m.updated_at,
            data: m.data,
          })),
        );

        await localDb.applyPushResults(pushRes.results);
        inFlightKeys = [];
      }

      // 2. Pull server delta changes since last cursor (1 single Postgres round-trip)
      const lastPulledAt = await localDb.getMeta('last_pulled_at');
      const pullRes = await apiClient.syncPull(token, lastPulledAt);
      await localDb.applyServerChanges(pullRes.changes);
      await localDb.setMeta('last_pulled_at', pullRes.server_time);
      if (shouldMarkAutoRetryDone) {
        await localDb.setMeta('auto_retry_v3', 'done').catch(() => {});
      }

      const [mutCount, upCount, failedCount] = await Promise.all([
        localDb.getPendingMutationCount(),
        localDb.getPendingUploadCount(),
        localDb.getFailedCount(),
      ]);

      const pendingTotal = mutCount + upCount;
      const nextStatus: SyncStatus = failedCount > 0 ? 'failed' : 'idle';

      // Schedule jittered exponential backoff retry only for items still eligible
      if (mutCount > failedCount) {
        this.scheduleRetry(token);
      } else {
        this.consecutiveFailures = 0;
      }

      this.emit({
        status: nextStatus,
        pendingCount: pendingTotal,
        failedCount,
        lastSyncedAt: pullRes.server_time,
        lastError: failedCount > 0 ? `${failedCount} item(s) failed to sync. Tap status to retry.` : null,
        dataVersion: this.snapshot.dataVersion + 1,
      });

      // 3. Decoupled background media upload queue (runs non-blocking after JSON sync)
      if (upCount > 0) {
        this.drainMediaUploads(token).catch(() => {});
      }
    } catch (err: any) {
      if (inFlightKeys.length > 0) {
        await localDb.resetMutationsPending(inFlightKeys).catch(() => {});
      }
      const isNetwork =
        err?.name === 'AbortError' ||
        err?.message?.includes('Network') ||
        err?.message?.includes('Failed to fetch') ||
        err?.status === undefined;

      this.consecutiveFailures = Math.min(this.consecutiveFailures + 1, 6);
      const failedCount = await localDb.getFailedCount().catch(() => 0);
      this.emit({
        status: isNetwork ? 'offline' : failedCount > 0 ? 'failed' : 'error',
        failedCount,
        lastError: isNetwork ? 'Offline — changes saved locally.' : err?.message || 'Sync error',
      });
    } finally {
      clearTimeout(wakingTimer);
      this.isRunning = false;
      if (this.queuedFollowUpToken) {
        const followToken = this.queuedFollowUpToken;
        this.queuedFollowUpToken = null;
        this.scheduleSync(followToken, 300);
      }
    }
  }

  private async drainMediaUploads(token: string): Promise<void> {
    if (this.isUploadingMedia) return;
    this.isUploadingMedia = true;

    try {
      const pendingUploads = await localDb.getPendingUploads();
      if (pendingUploads.length === 0) return;

      let uploadedAny = false;
      let cursor = 0;

      const runWorker = async () => {
        while (cursor < pendingUploads.length) {
          const upload: PendingUpload = pendingUploads[cursor++];
          try {
            const uploaded = await apiClient.uploadFile(token, upload);
            const existing = await localDb.getById<any>(upload.entity, upload.record_id);
            const ts = new Date().toISOString();

            if (existing) {
              const updatedRecord = {
                ...existing,
                [upload.field]: uploaded.url,
                updated_at: ts,
                _pending: true,
              };
              await localDb.put(upload.entity, updatedRecord);
              await localDb.enqueueMutation({
                idempotency_key: generateUuid(),
                entity: upload.entity,
                action: 'update',
                record_id: upload.record_id,
                updated_at: ts,
                data: updatedRecord,
              });
            }

            await localDb.patchOutboxRecordField(upload.entity, upload.record_id, upload.field, uploaded.url);
            await localDb.removeUpload(upload.id);
            uploadedAny = true;
          } catch (uploadErr: any) {
            const msg = uploadErr?.message || 'Image upload failed.';
            await localDb.recordUploadFailure(upload.id, msg);
          }
        }
      };

      const workers = Array.from(
        { length: Math.min(UPLOAD_CONCURRENCY, pendingUploads.length) },
        () => runWorker(),
      );
      await Promise.all(workers);

      await this.refreshPendingCount();

      // Push the lightweight image_url updates once media uploads finish
      if (uploadedAny) {
        this.scheduleSync(token, 400);
      }
    } finally {
      this.isUploadingMedia = false;
    }
  }
}

export const syncManager = new SyncManager();
