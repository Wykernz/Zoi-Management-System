import { localDb } from '@/db';
import { isStandalonePwa } from '@/db/storageHealth';
import type { AuthUser } from '@/types/models';

const LEGACY_TOKEN_KEY = 'zoi_sanctum_token';
const LEGACY_USER_KEY = 'zoi_auth_user';
const IDB_SESSION_KEY = 'auth_session_v1';

function scopedKeys() {
  const mode = isStandalonePwa() ? 'standalone' : 'browser';
  return {
    tokenKey: `zoi_${mode}_sanctum_token`,
    userKey: `zoi_${mode}_auth_user`,
  };
}

export const authStorage = {
  async load(): Promise<{ token: string | null; user: AuthUser | null }> {
    const { tokenKey, userKey } = scopedKeys();

    // 1. Prefer mode-scoped localStorage (isolates Safari tab vs Home Screen PWA)
    try {
      if (typeof window !== 'undefined' && window.localStorage) {
        const scopedToken = window.localStorage.getItem(tokenKey);
        const scopedUserRaw = window.localStorage.getItem(userKey);
        if (scopedToken) {
          return {
            token: scopedToken,
            user: scopedUserRaw ? (JSON.parse(scopedUserRaw) as AuthUser) : null,
          };
        }

        // One-way fallback read from legacy keys so existing logged-in users stay signed in
        const legacyToken = window.localStorage.getItem(LEGACY_TOKEN_KEY);
        const legacyUserRaw = window.localStorage.getItem(LEGACY_USER_KEY);
        if (legacyToken) {
          const user = legacyUserRaw ? (JSON.parse(legacyUserRaw) as AuthUser) : null;
          try {
            window.localStorage.setItem(tokenKey, legacyToken);
            if (legacyUserRaw) window.localStorage.setItem(userKey, legacyUserRaw);
          } catch {
            // Ignore quota errors during migration
          }
          return { token: legacyToken, user };
        }
      }
    } catch {
      // Fallback to IndexedDB mirror below
    }

    // 2. Durable IndexedDB fallback if iOS WebKit cleared or blocked localStorage
    try {
      const raw = await localDb.getMeta(IDB_SESSION_KEY);
      if (raw) {
        const parsed = JSON.parse(raw) as { token: string; user: AuthUser | null };
        if (parsed?.token) {
          return { token: parsed.token, user: parsed.user ?? null };
        }
      }
    } catch {
      // Ignore
    }

    return { token: null, user: null };
  },

  async save(token: string, user: AuthUser): Promise<void> {
    const { tokenKey, userKey } = scopedKeys();
    try {
      if (typeof window !== 'undefined' && window.localStorage) {
        window.localStorage.setItem(tokenKey, token);
        window.localStorage.setItem(userKey, JSON.stringify(user));
      }
    } catch {
      // Mirror to IndexedDB below even if localStorage hits quota
    }
    try {
      await localDb.setMeta(IDB_SESSION_KEY, JSON.stringify({ token, user }));
    } catch {
      // Ignore
    }
  },

  async clear(): Promise<void> {
    const { tokenKey, userKey } = scopedKeys();
    try {
      if (typeof window !== 'undefined' && window.localStorage) {
        window.localStorage.removeItem(tokenKey);
        window.localStorage.removeItem(userKey);
        window.localStorage.removeItem(LEGACY_TOKEN_KEY);
        window.localStorage.removeItem(LEGACY_USER_KEY);
      }
    } catch {
      // Ignore
    }
    try {
      await localDb.setMeta(IDB_SESSION_KEY, '');
    } catch {
      // Ignore
    }
  },
};
