import { Platform, type ViewStyle } from 'react-native';
export { todayManilaDate as todayIsoDate, nowIso, formatManilaDate, formatManilaDateTime } from './utils/datetime';

export const spacing = {
  xs: 4,
  sm: 8,
  md: 12,
  lg: 16,
  xl: 22,
  xxl: 28,
} as const;

export const radii = {
  sm: 10,
  md: 16,
  lg: 24,
  xl: 30,
  pill: 999,
} as const;

export const motion = {
  fast: 280,
  normal: 340,
  slow: 400,
  spring: { damping: 18, stiffness: 180, mass: 0.9 },
} as const;

export const theme = {
  // iOS 26 Liquid Glass monochrome + system blue accents
  primary: '#0A0A0C',
  primaryHover: '#27272A',
  primarySoft: 'rgba(10, 10, 12, 0.08)',
  primaryBorder: 'rgba(255, 255, 255, 0.85)',
  accent: '#007AFF',
  accentSoft: 'rgba(0, 122, 255, 0.12)',
  stageDark: '#161618',
  bg: '#F4F5F8',
  surface: 'rgba(255, 255, 255, 0.72)',
  surfaceAlt: 'rgba(15, 23, 42, 0.06)',
  border: 'rgba(255, 255, 255, 0.88)',
  borderSubtle: 'rgba(15, 23, 42, 0.08)',
  ink: '#0A0A0C',
  muted: '#52525B',
  success: '#16A34A',
  successSoft: 'rgba(22, 163, 74, 0.14)',
  warning: '#D97706',
  warningSoft: 'rgba(217, 119, 6, 0.14)',
  danger: '#DC2626',
  dangerSoft: 'rgba(220, 38, 38, 0.12)',
};

const webGlassCard =
  Platform.OS === 'web'
    ? ({
        backdropFilter: 'blur(28px) saturate(185%)',
        WebkitBackdropFilter: 'blur(28px) saturate(185%)',
        boxShadow:
          'inset 0 1px 1px rgba(255, 255, 255, 0.92), inset 0 0 28px rgba(255, 255, 255, 0.36), 0 12px 32px rgba(15, 23, 42, 0.08)',
      } as unknown as ViewStyle)
    : ({
        shadowColor: '#0F172A',
        shadowOpacity: 0.08,
        shadowRadius: 16,
        shadowOffset: { width: 0, height: 8 },
        elevation: 4,
      } as ViewStyle);

const webGlassDark =
  Platform.OS === 'web'
    ? ({
        backdropFilter: 'blur(20px) saturate(160%)',
        WebkitBackdropFilter: 'blur(20px) saturate(160%)',
        boxShadow:
          'inset 0 1px 0 rgba(255, 255, 255, 0.35), 0 6px 20px rgba(0, 0, 0, 0.25)',
      } as unknown as ViewStyle)
    : ({} as ViewStyle);

const webGlassModal =
  Platform.OS === 'web'
    ? ({
        backdropFilter: 'blur(38px) saturate(190%)',
        WebkitBackdropFilter: 'blur(38px) saturate(190%)',
        boxShadow:
          'inset 0 1.5px 1px rgba(255, 255, 255, 0.95), inset 0 0 42px rgba(255, 255, 255, 0.48), 0 24px 64px rgba(0, 0, 0, 0.22)',
      } as unknown as ViewStyle)
    : ({
        shadowColor: '#000000',
        shadowOpacity: 0.2,
        shadowRadius: 24,
        shadowOffset: { width: 0, height: 12 },
        elevation: 10,
      } as ViewStyle);

const webGlassDock =
  Platform.OS === 'web'
    ? ({
        backdropFilter: 'blur(32px) saturate(195%)',
        WebkitBackdropFilter: 'blur(32px) saturate(195%)',
        boxShadow:
          'inset 0 1px 1px rgba(255, 255, 255, 0.96), inset 0 0 24px rgba(255, 255, 255, 0.42), 0 16px 40px rgba(15, 23, 42, 0.14)',
      } as unknown as ViewStyle)
    : ({
        shadowColor: '#0F172A',
        shadowOpacity: 0.14,
        shadowRadius: 20,
        shadowOffset: { width: 0, height: 10 },
        elevation: 8,
      } as ViewStyle);

export const glassCard: ViewStyle = {
  backgroundColor: 'rgba(255, 255, 255, 0.72)',
  borderRadius: 24,
  borderWidth: 1,
  borderColor: 'rgba(255, 255, 255, 0.9)',
  ...webGlassCard,
};

export const glassCardDark: ViewStyle = {
  backgroundColor: 'rgba(255, 255, 255, 0.14)',
  borderRadius: 999,
  borderWidth: 1,
  borderColor: 'rgba(255, 255, 255, 0.28)',
  ...webGlassDark,
};

export const glassPill: ViewStyle = {
  backgroundColor: 'rgba(255, 255, 255, 0.68)',
  borderRadius: 999,
  borderWidth: 1,
  borderColor: 'rgba(255, 255, 255, 0.86)',
  ...webGlassCard,
};

export const glassPillActive: ViewStyle = {
  backgroundColor: '#0A0A0C',
  borderRadius: 999,
  borderWidth: 1,
  borderColor: 'rgba(255, 255, 255, 0.25)',
  ...(Platform.OS === 'web'
    ? ({
        boxShadow: 'inset 0 1px 0 rgba(255,255,255,0.28), 0 6px 18px rgba(0,0,0,0.2)',
      } as unknown as ViewStyle)
    : {}),
};

export const glassModal: ViewStyle = {
  backgroundColor: 'rgba(255, 255, 255, 0.82)',
  borderRadius: 30,
  borderWidth: 1.2,
  borderColor: 'rgba(255, 255, 255, 0.95)',
  ...webGlassModal,
};

export const glassInput: ViewStyle = {
  backgroundColor: 'rgba(255, 255, 255, 0.72)',
  borderRadius: 16,
  borderWidth: 1,
  borderColor: 'rgba(15, 23, 42, 0.1)',
};

export const glassDock: ViewStyle = {
  backgroundColor: 'rgba(255, 255, 255, 0.76)',
  borderRadius: 32,
  borderWidth: 1.2,
  borderColor: 'rgba(255, 255, 255, 0.94)',
  ...webGlassDock,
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
