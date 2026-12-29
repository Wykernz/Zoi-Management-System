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
  // Dark Luxury Blue ("Midnight Sapphire") + Electric Sapphire accents
  primary: '#2563EB',
  primaryHover: '#1D4ED8',
  primarySoft: 'rgba(37, 99, 235, 0.18)',
  primaryBorder: 'rgba(191, 219, 254, 0.24)',
  accent: '#60A5FA',
  accentSoft: 'rgba(96, 165, 250, 0.16)',
  stageDark: '#050914',
  bg: '#050914',
  surface: 'rgba(16, 24, 42, 0.48)',
  surfaceAlt: 'rgba(147, 197, 253, 0.10)',
  border: 'rgba(191, 219, 254, 0.18)',
  borderSubtle: 'rgba(191, 219, 254, 0.12)',
  ink: '#F8FAFC',
  muted: '#94A3B8',
  success: '#4ADE80',
  successSoft: 'rgba(22, 163, 74, 0.18)',
  warning: '#FBBF24',
  warningSoft: 'rgba(217, 119, 6, 0.18)',
  danger: '#F87171',
  dangerSoft: 'rgba(220, 38, 38, 0.18)',
};

const webGlassCard =
  Platform.OS === 'web'
    ? ({
        backdropFilter: 'blur(26px) saturate(170%)',
        WebkitBackdropFilter: 'blur(26px) saturate(170%)',
        boxShadow:
          'inset 0 1px 0 rgba(191, 219, 254, 0.22), 0 12px 32px rgba(0, 0, 0, 0.34)',
      } as unknown as ViewStyle)
    : ({
        shadowColor: '#000000',
        shadowOpacity: 0.3,
        shadowRadius: 16,
        shadowOffset: { width: 0, height: 8 },
        elevation: 5,
      } as ViewStyle);

const webGlassDark =
  Platform.OS === 'web'
    ? ({
        backdropFilter: 'blur(20px) saturate(160%)',
        WebkitBackdropFilter: 'blur(20px) saturate(160%)',
        boxShadow:
          'inset 0 1px 0 rgba(191, 219, 254, 0.28), 0 6px 20px rgba(0, 0, 0, 0.3)',
      } as unknown as ViewStyle)
    : ({} as ViewStyle);

const webGlassModal =
  Platform.OS === 'web'
    ? ({
        backdropFilter: 'blur(36px) saturate(180%)',
        WebkitBackdropFilter: 'blur(36px) saturate(180%)',
        boxShadow:
          'inset 0 1px 0 rgba(191, 219, 254, 0.28), 0 24px 64px rgba(0, 0, 0, 0.55)',
      } as unknown as ViewStyle)
    : ({
        shadowColor: '#000000',
        shadowOpacity: 0.45,
        shadowRadius: 24,
        shadowOffset: { width: 0, height: 12 },
        elevation: 12,
      } as ViewStyle);

const webGlassDock =
  Platform.OS === 'web'
    ? ({
        backdropFilter: 'blur(32px) saturate(185%)',
        WebkitBackdropFilter: 'blur(32px) saturate(185%)',
        boxShadow:
          'inset 0 1px 0 rgba(191, 219, 254, 0.26), 0 16px 40px rgba(0, 0, 0, 0.5)',
      } as unknown as ViewStyle)
    : ({
        shadowColor: '#000000',
        shadowOpacity: 0.4,
        shadowRadius: 20,
        shadowOffset: { width: 0, height: 10 },
        elevation: 10,
      } as ViewStyle);

export const glassCard: ViewStyle = {
  backgroundColor: 'rgba(16, 24, 42, 0.48)',
  borderRadius: 24,
  borderWidth: 1,
  borderColor: 'rgba(191, 219, 254, 0.18)',
  ...webGlassCard,
};

export const glassCardDark: ViewStyle = {
  backgroundColor: 'rgba(30, 58, 138, 0.32)',
  borderRadius: 999,
  borderWidth: 1,
  borderColor: 'rgba(191, 219, 254, 0.24)',
  ...webGlassDark,
};

export const glassPill: ViewStyle = {
  backgroundColor: 'rgba(16, 24, 42, 0.56)',
  borderRadius: 999,
  borderWidth: 1,
  borderColor: 'rgba(191, 219, 254, 0.20)',
  ...webGlassCard,
};

export const glassPillActive: ViewStyle = {
  backgroundColor: '#2563EB',
  borderRadius: 999,
  borderWidth: 1,
  borderColor: 'rgba(191, 219, 254, 0.45)',
  ...(Platform.OS === 'web'
    ? ({
        boxShadow: 'inset 0 1px 0 rgba(255,255,255,0.35), 0 6px 20px rgba(37,99,235,0.45)',
      } as unknown as ViewStyle)
    : {}),
};

export const glassModal: ViewStyle = {
  backgroundColor: 'rgba(10, 18, 36, 0.88)',
  borderRadius: 30,
  borderWidth: 1.2,
  borderColor: 'rgba(191, 219, 254, 0.24)',
  ...webGlassModal,
};

export const glassInput: ViewStyle = {
  backgroundColor: 'rgba(15, 23, 42, 0.68)',
  borderRadius: 16,
  borderWidth: 1,
  borderColor: 'rgba(147, 197, 253, 0.22)',
};

export const glassDock: ViewStyle = {
  backgroundColor: 'rgba(10, 18, 36, 0.78)',
  borderRadius: 32,
  borderWidth: 1.2,
  borderColor: 'rgba(191, 219, 254, 0.20)',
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
