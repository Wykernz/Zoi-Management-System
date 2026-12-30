export interface WebStorageDiagnostics {
  persisted: boolean | null;
  usageMb: number | null;
  quotaMb: number | null;
  standalone: boolean;
  quotaError: string | null;
}

let persistPromise: Promise<boolean | null> | null = null;
let cachedPersisted: boolean | null = null;
let lastQuotaError: string | null = null;

export function isStandalonePwa(): boolean {
  if (typeof window === 'undefined') return false;
  try {
    const mediaMatch =
      typeof window.matchMedia === 'function' &&
      window.matchMedia('(display-mode: standalone)').matches;
    const iosStandalone = Boolean((window.navigator as any)?.standalone);
    return mediaMatch || iosStandalone;
  } catch {
    return false;
  }
}

export function recordQuotaError(message: string): void {
  lastQuotaError = message;
}

export function clearQuotaError(): void {
  lastQuotaError = null;
}

/**
 * Strip client-only local URIs and any inline base64 data URIs before writing
 * to the outbox or sending JSON over POST /api/sync/push.
 */
export function sanitizeOutboxPayload(data: Record<string, any>): Record<string, any> {
  if (!data || typeof data !== 'object') return {};
  const cleaned: Record<string, any> = {};
  for (const [key, value] of Object.entries(data)) {
    if (key === 'local_image_uri' || key === 'local_receipt_uri' || key === '_pending') {
      continue;
    }
    if (typeof value === 'string' && value.startsWith('data:image/')) {
      continue;
    }
    cleaned[key] = value;
  }
  return cleaned;
}

export function initWebStoragePersistence(): Promise<boolean | null> {
  if (persistPromise) return persistPromise;
  if (typeof navigator === 'undefined' || !navigator.storage?.persist) {
    return Promise.resolve(null);
  }

  persistPromise = (async () => {
    try {
      const already = navigator.storage.persisted
        ? await navigator.storage.persisted()
        : false;
      if (already) {
        cachedPersisted = true;
        return true;
      }
      const granted = await navigator.storage.persist();
      cachedPersisted = granted;
      return granted;
    } catch {
      return null;
    }
  })();

  return persistPromise;
}

export async function getStorageDiagnostics(): Promise<WebStorageDiagnostics> {
  const standalone = isStandalonePwa();
  let persisted = cachedPersisted;
  let usageMb: number | null = null;
  let quotaMb: number | null = null;

  if (typeof navigator !== 'undefined' && navigator.storage) {
    try {
      if (persisted === null && navigator.storage.persisted) {
        persisted = await navigator.storage.persisted();
        cachedPersisted = persisted;
      }
      if (navigator.storage.estimate) {
        const est = await navigator.storage.estimate();
        if (typeof est.usage === 'number') {
          usageMb = Math.round((est.usage / (1024 * 1024)) * 100) / 100;
        }
        if (typeof est.quota === 'number') {
          quotaMb = Math.round((est.quota / (1024 * 1024)) * 10) / 10;
        }
      }
    } catch {
      // Ignore WebKit storage estimate errors
    }
  }

  return {
    persisted,
    usageMb,
    quotaMb,
    standalone,
    quotaError: lastQuotaError,
  };
}
