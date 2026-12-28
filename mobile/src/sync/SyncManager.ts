import { apiClient } from '@/api/client';
import { localDb } from '@/db';
import type { SyncStatus } from '@/types/models';

export interface SyncSnapshot {
  status: SyncStatus;
  pendingCount: number;
  lastSyncedAt: string | null;
  lastError: string | null;
  dataVersion: number;
}

type Listener = (snapshot: SyncSnapshot) => void;

export class SyncManager {
  private isRunning = false;
  private listeners = new Set<Listener>();
  private snapshot: SyncSnapshot = {
    status: 'idle',
    pendingCount: 0,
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

  async refreshPendingCount() {
    const [mutCount, upCount, lastPulled] = await Promise.all([
      localDb.getPendingMutationCount(),
      localDb.getPendingUploadCount(),
      localDb.getMeta('last_pulled_at'),
    ]);
    this.emit({
      pendingCount: mutCount + upCount,
      lastSyncedAt: lastPulled,
    });
  }

  notifyLocalChange() {
    this.emit({ dataVersion: this.snapshot.dataVersion + 1 });
    this.refreshPendingCount().catch(() => {});
  }

  async syncNow(token: string | null): Promise<void> {
    if (!token || this.isRunning) return;

    this.isRunning = true;
    this.emit({ status: 'syncing', lastError: null });

    // Detect Render free-tier cold start (>4s) to show friendly message
    const wakingTimer = setTimeout(() => {
      if (this.isRunning) {
        this.emit({ status: 'waking' });
      }
    }, 4000);

    try {
      // 1. Upload queued offline images first so returned URLs attach to outbox records
      const pendingUploads = await localDb.getPendingUploads();
      for (const upload of pendingUploads) {
        try {
          const uploaded = await apiClient.uploadFile(token, upload);
          const existing = await localDb.getById<any>(upload.entity, upload.record_id);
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

      // 2. Push queued outbox mutations (idempotent + LWW)
      const pendingMutations = await localDb.getPendingMutations();
      if (pendingMutations.length > 0) {
        const pushRes = await apiClient.syncPush(
          token,
          pendingMutations.map((m) => ({
            idempotency_key: m.idempotency_key,
            entity: m.entity,
            action: m.action,
            id: m.record_id,
            updated_at: m.updated_at,
            data: m.data,
          })),
        );

        for (const result of pushRes.results) {
          if (result.status === 'accepted' || result.status === 'duplicate') {
            if (result.server_record) {
              await localDb.put(result.entity, { ...result.server_record, _pending: false });
            }
            await localDb.markMutationDone(result.idempotency_key);
          } else if (result.status === 'conflict_server_wins') {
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

      const [mutCount, upCount] = await Promise.all([
        localDb.getPendingMutationCount(),
        localDb.getPendingUploadCount(),
      ]);

      // 4. Refresh UI screens immediately
      this.emit({
        status: 'idle',
        pendingCount: mutCount + upCount,
        lastSyncedAt: pullRes.server_time,
        lastError: null,
        dataVersion: this.snapshot.dataVersion + 1,
      });
    } catch (err: any) {
      const isNetwork =
        err?.name === 'AbortError' ||
        err?.message?.includes('Network') ||
        err?.message?.includes('Failed to fetch') ||
        err?.status === undefined;

      this.emit({
        status: isNetwork ? 'offline' : 'error',
        lastError: isNetwork ? 'Offline — changes saved locally.' : err?.message || 'Sync error',
      });
    } finally {
      clearTimeout(wakingTimer);
      this.isRunning = false;
    }
  }
}

export const syncManager = new SyncManager();
