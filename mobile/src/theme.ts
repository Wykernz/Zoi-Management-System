export const theme = {
  primary: '#2563EB',
  primaryHover: '#1D4ED8',
  primarySoft: '#EFF6FF',
  primaryBorder: '#BFDBFE',
  accent: '#0EA5E9',
  accentSoft: '#F0F9FF',
  bg: '#F6F9FC',
  surface: '#FFFFFF',
  surfaceAlt: '#EDF2F8',
  border: '#E2E8F0',
  ink: '#0F172A',
  muted: '#64748B',
  success: '#16A34A',
  successSoft: '#F0FDF4',
  warning: '#D97706',
  warningSoft: '#FFFBEB',
  danger: '#DC2626',
  dangerSoft: '#FEF2F2',
};

export function formatMoney(amount: number | string | null | undefined): string {
  const num = Number(amount ?? 0);
  return (
    '₱' +
    (Number.isFinite(num) ? num : 0).toLocaleString('en-PH', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    })
  );
}

export function todayIsoDate(): string {
  const now = new Date();
  const y = now.getFullYear();
  const m = String(now.getMonth() + 1).padStart(2, '0');
  const d = String(now.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}

export function nowIso(): string {
  return new Date().toISOString();
}
