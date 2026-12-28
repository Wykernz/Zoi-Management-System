import type { AuthUser } from '@/types/models';

const TOKEN_KEY = 'zoi_sanctum_token';
const USER_KEY = 'zoi_auth_user';

export const authStorage = {
  async load(): Promise<{ token: string | null; user: AuthUser | null }> {
    try {
      const token = typeof window !== 'undefined' ? window.localStorage.getItem(TOKEN_KEY) : null;
      const rawUser = typeof window !== 'undefined' ? window.localStorage.getItem(USER_KEY) : null;
      const user = rawUser ? (JSON.parse(rawUser) as AuthUser) : null;
      return { token, user };
    } catch {
      return { token: null, user: null };
    }
  },

  async save(token: string, user: AuthUser): Promise<void> {
    try {
      if (typeof window !== 'undefined') {
        window.localStorage.setItem(TOKEN_KEY, token);
        window.localStorage.setItem(USER_KEY, JSON.stringify(user));
      }
    } catch {
      // Ignore storage quota errors
    }
  },

  async clear(): Promise<void> {
    try {
      if (typeof window !== 'undefined') {
        window.localStorage.removeItem(TOKEN_KEY);
        window.localStorage.removeItem(USER_KEY);
      }
    } catch {
      // Ignore
    }
  },
};
