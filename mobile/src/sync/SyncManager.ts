import { apiClient } from '@/api/client';
import { localDb } from '@/db';
import type { SyncStatus } from '@/types/models';

const PUSH_BATCH_SIZE = 50;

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

  private scheduleRetry(token: string, delayMs = 30_000) {
    this.clearRetryTimer();
    this.retryTimer = setTimeout(() => {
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

  async syncNow(token: string | null): Promise<void> {
    if (!token || this.isRunning) return;

    this.clearRetryTimer();
    this.isRunning = true;
    this.emit({ status: 'syncing', lastError: null });

    const wakingTimer = setTimeout(() => {
      if (this.isRunning) {
        this.emit({ status: 'waking' });
      }
    }, 4000);

    try {
      // 1. Upload queued offline images first (never lose local image on failure)
      const pendingUploads = await localDb.getPendingUploads();
      for (const upload of pendingUploads) {
        try {
          const existing = await localDb.getById<any>(upload.entity, upload.record_id);
          const alreadyRemote = existing?.[upload.field];
          if (typeof alreadyRemote === 'string' && /^https?:\/\//.test(alreadyRemote) && upload.attempts === 0) {
            // Leave existing queued upload only if explicitly new; skip redundant only on retry when already attached
          }

          const uploaded = await apiClient.uploadFile(token, upload);
          if (existing) {
            await localDb.put(upload.entity, {
              ...existing,
              [upload.field]: uploaded.url,
            });
          }
          await localDb.patchOutboxRecordField(upload.entity, upload.record_id, upload.field, uploaded.url);
          await localDb.removeUpload(upload.id);
        } catch {
          await localDb.recordUploadFailure(upload.id);
        }
      }

      // 2. Push queued outbox mutations in controlled batches (idempotent + LWW)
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
          if (result.status === 'accepted' || result.status === 'duplicate' || result.status === 'conflict_server_wins') {
            if (result.server_record) {
              await localDb.put(result.entity, { ...result.server_record, _pending: false });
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

      // 3. Pull server delta changes since last cursor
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

      // Schedule gentle auto-retry for items still in backoff (not yet permanently failed)
      if (pendingTotal > failedCount) {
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
}

export const syncManager = new SyncManager();
