import { apiClient } from '@/api/client';
import { generateUuid, localDb } from '@/db';
import type { PendingUpload, SyncStatus } from '@/types/models';

const PUSH_BATCH_SIZE = 50;
const UPLOAD_CONCURRENCY = 2;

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
    this.clearDebounceTimer();
    this.clearRetryTimer();
  }

  /**
   * Coalesces rapid local edits (e.g., checklist taps, multi-variant saves, or
   * NetInfo + AppState reconnect bursts) into a single batched network sync.
   */
  scheduleSync(token: string | null, delayMs = 1200) {
    if (!token) return;
    this.clearDebounceTimer();
    this.debounceTimer = setTimeout(() => {
      this.debounceTimer = null;
      this.syncNow(token).catch(() => {});
    }, delayMs);
  }

  private scheduleRetry(token: string, delayMs = 20_000) {
    this.clearRetryTimer();
    this.retryTimer = setTimeout(() => {
      this.retryTimer = null;
      this.syncNow(token).catch(() => {});
    }, delayMs);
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

  async retryFailed(token: string | null): Promise<void> {
    await localDb.retryFailed();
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
    if (!token || this.isRunning) return;

    this.clearDebounceTimer();
    this.clearRetryTimer();
    this.isRunning = true;
    this.emit({ status: 'syncing', lastError: null });

    const wakingTimer = setTimeout(() => {
      if (this.isRunning) {
        this.emit({ status: 'waking' });
      }
    }, 4000);

    try {
      // 1. Push queued JSON outbox mutations in controlled batches (idempotent + LWW)
      const pendingMutations = await localDb.getPendingMutations();
      for (let i = 0; i < pendingMutations.length; i += PUSH_BATCH_SIZE) {
        const batch = pendingMutations.slice(i, i + PUSH_BATCH_SIZE);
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

        for (const result of pushRes.results) {
          if (
            result.status === 'accepted' ||
            result.status === 'duplicate' ||
            result.status === 'conflict_server_wins'
          ) {
            if (result.server_record) {
              const existing = await localDb.getById<any>(result.entity, result.id);
              await localDb.put(result.entity, {
                ...result.server_record,
                ...(existing?.local_image_uri ? { local_image_uri: existing.local_image_uri } : {}),
                ...(existing?.local_receipt_uri ? { local_receipt_uri: existing.local_receipt_uri } : {}),
                _pending: false,
              });
            }
            await localDb.markMutationDone(result.idempotency_key);
          } else {
            await localDb.recordMutationFailure(
              result.idempotency_key,
              result.message || 'Server rejected mutation.',
            );
          }
        }
      }

      // 2. Pull server delta changes since last cursor (1 single Postgres round-trip)
      const lastPulledAt = await localDb.getMeta('last_pulled_at');
      const pullRes = await apiClient.syncPull(token, lastPulledAt);
      await localDb.applyServerChanges(pullRes.changes);
      await localDb.setMeta('last_pulled_at', pullRes.server_time);

      const [mutCount, upCount, failedCount] = await Promise.all([
        localDb.getPendingMutationCount(),
        localDb.getPendingUploadCount(),
        localDb.getFailedCount(),
      ]);

      const pendingTotal = mutCount + upCount;
      const nextStatus: SyncStatus = failedCount > 0 ? 'failed' : 'idle';

      // Schedule gentle auto-retry only for items still in backoff (never infinite loops)
      if (mutCount > failedCount) {
        this.scheduleRetry(token, 20_000);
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
      const isNetwork =
        err?.name === 'AbortError' ||
        err?.message?.includes('Network') ||
        err?.message?.includes('Failed to fetch') ||
        err?.status === undefined;

      const failedCount = await localDb.getFailedCount().catch(() => 0);
      this.emit({
        status: isNetwork ? 'offline' : failedCount > 0 ? 'failed' : 'error',
        failedCount,
        lastError: isNetwork ? 'Offline — changes saved locally.' : err?.message || 'Sync error',
      });
    } finally {
      clearTimeout(wakingTimer);
      this.isRunning = false;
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
          } catch {
            await localDb.recordUploadFailure(upload.id);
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
