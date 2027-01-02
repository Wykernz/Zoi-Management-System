const MANILA_TZ = 'Asia/Manila';

export function nowIso(): string {
  return new Date().toISOString();
}

export function todayManilaDate(): string {
  return toManilaDateKey(new Date()) || fallbackManilaDate(new Date());
}

function fallbackManilaDate(d: Date): string {
  const manilaMs = d.getTime() + 8 * 60 * 60 * 1000;
  const shifted = new Date(manilaMs);
  const y = shifted.getUTCFullYear();
  const m = String(shifted.getUTCMonth() + 1).padStart(2, '0');
  const day = String(shifted.getUTCDate()).padStart(2, '0');
  return `${y}-${m}-${day}`;
}

/**
 * Convert an ISO timestamp, date string (YYYY-MM-DD), or Date into a YYYY-MM-DD
 * calendar key in Asia/Manila timezone.
 */
export function toManilaDateKey(value?: string | Date | null): string {
  if (!value) return '';
  if (typeof value === 'string') {
    const trimmed = value.trim();
    if (/^\d{4}-\d{2}-\d{2}$/.test(trimmed)) return trimmed;
    const parsed = new Date(trimmed);
    if (Number.isNaN(parsed.getTime())) return trimmed.slice(0, 10);
    return toManilaDateKey(parsed);
  }
  try {
    return new Intl.DateTimeFormat('en-CA', {
      timeZone: MANILA_TZ,
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
    }).format(value);
  } catch {
    return fallbackManilaDate(value);
  }
}

export function manilaDateDaysAgo(daysAgo: number): { key: string; label: string } {
  const d = new Date(Date.now() - daysAgo * 24 * 60 * 60 * 1000);
  const key = toManilaDateKey(d);
  try {
    const label = new Intl.DateTimeFormat('en-US', {
      timeZone: MANILA_TZ,
      month: 'short',
      day: 'numeric',
    }).format(d);
    return { key, label };
  } catch {
    return { key, label: key.slice(5) };
  }
}

/**
 * Returns the Monday–Sunday date bounds (YYYY-MM-DD) for the current week in Asia/Manila.
 */
export function manilaWeekBounds(): { start: string; end: string; label: string } {
  const todayKey = todayManilaDate();
  const base = new Date(`${todayKey}T12:00:00+08:00`);
  const dayOfWeek = base.getUTCDay(); // 0 = Sun, 1 = Mon ... 6 = Sat (at 12:00+08 == 04:00 UTC same day)
  const diffToMonday = dayOfWeek === 0 ? 6 : dayOfWeek - 1;
  const startDate = new Date(base.getTime() - diffToMonday * 24 * 60 * 60 * 1000);
  const endDate = new Date(startDate.getTime() + 6 * 24 * 60 * 60 * 1000);
  const start = toManilaDateKey(startDate);
  const end = toManilaDateKey(endDate);
  try {
    const fmt = new Intl.DateTimeFormat('en-US', {
      timeZone: MANILA_TZ,
      month: 'short',
      day: 'numeric',
    });
    return { start, end, label: `${fmt.format(startDate)} – ${fmt.format(endDate)}` };
  } catch {
    return { start, end, label: `${start.slice(5)} – ${end.slice(5)}` };
  }
}

export function formatManilaDate(value?: string | null): string {
  if (!value) return '—';
  const parsed = new Date(value.length === 10 ? `${value}T00:00:00+08:00` : value);
  if (Number.isNaN(parsed.getTime())) return value;
  try {
    return new Intl.DateTimeFormat('en-PH', {
      timeZone: MANILA_TZ,
      month: 'short',
      day: 'numeric',
      year: 'numeric',
    }).format(parsed);
  } catch {
    return value.slice(0, 10);
  }
}

export function formatManilaDateTime(value?: string | null): string {
  if (!value) return '—';
  const parsed = new Date(value);
  if (Number.isNaN(parsed.getTime())) return value;
  try {
    return new Intl.DateTimeFormat('en-PH', {
      timeZone: MANILA_TZ,
      month: 'short',
      day: 'numeric',
      year: 'numeric',
      hour: 'numeric',
      minute: '2-digit',
      hour12: true,
    }).format(parsed);
  } catch {
    return value.replace('T', ' ').slice(0, 16);
  }
}

export function isValidIsoDate(value: string): boolean {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const d = new Date(`${value}T00:00:00+08:00`);
  return !Number.isNaN(d.getTime());
}
