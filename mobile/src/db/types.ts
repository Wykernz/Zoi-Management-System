import type {
  BaseRecord,
  OutboxMutation,
  PendingUpload,
  SyncEntityName,
} from '@/types/models';

export interface PushResultItem {
  idempotency_key: string;
  entity: SyncEntityName;
  id: string;
  status: string;
  message?: string;
  server_record?: Record<string, any> | null;
}

export interface LocalDatabase {
  init(): Promise<void>;
  list<T extends BaseRecord>(entity: SyncEntityName): Promise<T[]>;
  getById<T extends BaseRecord>(entity: SyncEntityName, id: string): Promise<T | null>;
  put<T extends BaseRecord>(entity: SyncEntityName, record: T): Promise<void>;
  bulkPut<T extends BaseRecord>(entity: SyncEntityName, records: T[]): Promise<void>;
  applyServerChanges(changes: Partial<Record<SyncEntityName, BaseRecord[]>>): Promise<void>;
  enqueueMutation(mutation: Omit<OutboxMutation, 'attempts' | 'next_retry_at' | 'created_at'>): Promise<void>;
  getPendingMutations(): Promise<OutboxMutation[]>;
  getPendingMutationCount(): Promise<number>;
  getFailedCount(): Promise<number>;
  getFailedItems(): Promise<Array<{ id: string; entity: string; error: string }>>;
  retryFailed(): Promise<void>;
  discardFailed(): Promise<void>;
  markMutationsSyncing(keys: string[]): Promise<void>;
  resetMutationsPending(keys: string[]): Promise<void>;
  applyPushResults(results: PushResultItem[]): Promise<void>;
  markMutationDone(idempotencyKey: string): Promise<void>;
  recordMutationFailure(idempotencyKey: string, errorMessage: string): Promise<void>;
  patchOutboxRecordField(entity: SyncEntityName, recordId: string, field: string, value: string): Promise<void>;
  enqueueUpload(upload: Omit<PendingUpload, 'attempts' | 'next_retry_at' | 'created_at'>): Promise<void>;
  getPendingUploads(): Promise<PendingUpload[]>;
  getPendingUploadCount(): Promise<number>;
  removeUpload(id: string): Promise<void>;
  recordUploadFailure(id: string, errorMessage?: string): Promise<void>;
  getMeta(key: string): Promise<string | null>;
  setMeta(key: string, value: string): Promise<void>;
  clearAllData(): Promise<void>;
}
