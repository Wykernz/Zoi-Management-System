import { Platform } from 'react-native';
import type { AuthUser, BaseRecord, PendingUpload, SyncEntityName } from '@/types/models';

export const API_BASE_URL = (
  process.env.EXPO_PUBLIC_API_URL || 'http://127.0.0.1:8000'
).replace(/\/+$/, '');

function createRequestId(): string {
  return `zoi-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 8)}`;
}

export class ApiError extends Error {
  constructor(
    message: string,
    public status: number,
    public requestId?: string,
  ) {
    super(message);
    this.name = 'ApiError';
  }
}

function isRetryableStatus(status: number): boolean {
  return status === 502 || status === 503 || status === 504;
}

export async function apiFetch<T>(
  path: string,
  options: RequestInit & { token?: string | null; timeoutMs?: number; retries?: number } = {},
): Promise<T> {
  const { token, timeoutMs = 25_000, retries, headers, ...rest } = options;
  const method = (rest.method || 'GET').toUpperCase();
  const maxRetries = retries ?? (method === 'GET' ? 2 : 0);
  const requestId = createRequestId();

  let lastError: unknown;
  for (let attempt = 0; attempt <= maxRetries; attempt++) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeoutMs);

    try {
      const mergedHeaders: Record<string, string> = {
        Accept: 'application/json',
        'X-Request-Id': requestId,
        ...(headers as Record<string, string> | undefined),
      };

      if (!(rest.body instanceof FormData) && !mergedHeaders['Content-Type']) {
        mergedHeaders['Content-Type'] = 'application/json';
      }

      if (token) {
        mergedHeaders.Authorization = `Bearer ${token}`;
      }

      const res = await fetch(`${API_BASE_URL}${path}`, {
        ...rest,
        headers: mergedHeaders,
        signal: controller.signal,
      });

      const responseRequestId = res.headers.get('X-Request-Id') || requestId;
      const text = await res.text();
      let json: any = null;
      try {
        json = text ? JSON.parse(text) : null;
      } catch {
        json = null;
      }

      if (!res.ok) {
        const msg =
          json?.message ||
          (json?.errors ? Object.values(json.errors).flat().join(' ') : null) ||
          `Request failed (${res.status})`;
        const err = new ApiError(msg, res.status, responseRequestId);
        if (attempt < maxRetries && isRetryableStatus(res.status)) {
          lastError = err;
          await new Promise((r) => setTimeout(r, (attempt === 0 ? 800 : 2000) + Math.floor(Math.random() * 250)));
          continue;
        }
        throw err;
      }

      return json as T;
    } catch (err: any) {
      lastError = err;
      const isTransient =
        err?.name === 'AbortError' ||
        err?.message?.includes('Network') ||
        err?.message?.includes('Failed to fetch');
      if (attempt < maxRetries && isTransient) {
        await new Promise((r) => setTimeout(r, (attempt === 0 ? 800 : 2000) + Math.floor(Math.random() * 250)));
        continue;
      }
      throw err;
    } finally {
      clearTimeout(timer);
    }
  }

  throw lastError;
}

export const apiClient = {
  health() {
    return apiFetch<{ status: string; timestamp: string }>('/api/health', { timeoutMs: 12_000 });
  },

  login(email: string, password: string) {
    return apiFetch<{ token: string; user: AuthUser }>('/api/auth/login', {
      method: 'POST',
      body: JSON.stringify({
        email,
        password,
        device_name: Platform.OS === 'web' ? 'zoi-ios-pwa' : `zoi-${Platform.OS}`,
      }),
    });
  },

  logout(token: string) {
    return apiFetch<{ message: string }>('/api/auth/logout', {
      method: 'POST',
      token,
      timeoutMs: 10_000,
    });
  },

  me(token: string) {
    return apiFetch<{ user: AuthUser }>('/api/auth/me', { token });
  },

  uploadFile(token: string, upload: PendingUpload) {
    const form = new FormData();
    form.append('folder', upload.folder);

    if (Platform.OS === 'web' && upload.blob) {
      form.append('file', upload.blob, upload.file_name);
    } else if (upload.local_uri) {
      form.append('file', {
        uri: upload.local_uri,
        name: upload.file_name,
        type: upload.mime_type || 'image/jpeg',
      } as any);
    } else {
      throw new Error('No image payload found for queued upload.');
    }

    return apiFetch<{ path: string; url: string; disk: string }>('/api/uploads', {
      method: 'POST',
      token,
      body: form,
      timeoutMs: 45_000,
    });
  },

  syncPush(
    token: string,
    mutations: Array<{
      idempotency_key: string;
      entity: SyncEntityName;
      action: 'create' | 'update' | 'delete';
      id: string;
      updated_at: string;
      data: Record<string, any>;
    }>,
  ) {
    return apiFetch<{
      server_time: string;
      results: Array<{
        idempotency_key: string;
        entity: SyncEntityName;
        id: string;
        status: 'accepted' | 'duplicate' | 'conflict_server_wins' | 'rejected';
        message?: string;
        server_record?: BaseRecord;
      }>;
    }>('/api/sync/push', {
      method: 'POST',
      token,
      body: JSON.stringify({ mutations }),
      timeoutMs: 45_000,
    });
  },

  syncPull(token: string, since?: string | null) {
    const query = since ? `?since=${encodeURIComponent(since)}` : '';
    return apiFetch<{
      server_time: string;
      since: string | null;
      changes: Partial<Record<SyncEntityName, BaseRecord[]>>;
    }>(`/api/sync/pull${query}`, { token, timeoutMs: 45_000 });
  },
};
