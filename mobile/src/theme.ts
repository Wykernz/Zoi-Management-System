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
  fast: 260,
  normal: 340,
  slow: 420,
  spring: { damping: 18, stiffness: 180, mass: 0.9 },
} as const;

// Adapted from Figma "Bakery management system (Community)" (4Ci3njpkrFPHmMFoFPC3xu, frames 3:18 & 6:7):
// Deep espresso backdrop (#140B08 / #2B1712 / #6B3D24), brioche amber primary (#F99333),
// and warm vanilla-cream hairline accents (#F7E9B2) with high-contrast cream ink (#FFFDF7).
export const theme = {
  primary: '#F99333',
  primaryHover: '#EA580C',
  primarySoft: 'rgba(249, 147, 51, 0.20)',
  primaryBorder: 'rgba(247, 233, 178, 0.28)',
  accent: '#F7E9B2',
  accentSoft: 'rgba(247, 233, 178, 0.16)',
  stageDark: '#140B08',
  bg: '#140B08',
  surface: 'rgba(43, 23, 18, 0.56)',
  surfaceAlt: 'rgba(247, 233, 178, 0.10)',
  border: 'rgba(247, 233, 178, 0.20)',
  borderSubtle: 'rgba(247, 233, 178, 0.12)',
  ink: '#FFFDF7',
  muted: '#D6C3B3',
  success: '#4ADE80',
  successSoft: 'rgba(22, 163, 74, 0.20)',
  warning: '#FBBF24',
  warningSoft: 'rgba(217, 119, 6, 0.22)',
  danger: '#F87171',
  dangerSoft: 'rgba(220, 38, 38, 0.22)',
};

const webGlassCard =
  Platform.OS === 'web'
    ? ({
        backdropFilter: 'blur(26px) saturate(165%)',
        WebkitBackdropFilter: 'blur(26px) saturate(165%)',
        boxShadow:
          'inset 0 1px 0 rgba(247, 233, 178, 0.20), 0 12px 32px rgba(0, 0, 0, 0.36)',
      } as unknown as ViewStyle)
    : ({
        shadowColor: '#000000',
        shadowOpacity: 0.32,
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
          'inset 0 1px 0 rgba(247, 233, 178, 0.24), 0 6px 20px rgba(0, 0, 0, 0.32)',
      } as unknown as ViewStyle)
    : ({} as ViewStyle);

const webGlassModal =
  Platform.OS === 'web'
    ? ({
        backdropFilter: 'blur(36px) saturate(180%)',
        WebkitBackdropFilter: 'blur(36px) saturate(180%)',
        boxShadow:
          'inset 0 1px 0 rgba(247, 233, 178, 0.28), 0 24px 64px rgba(0, 0, 0, 0.58)',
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
          'inset 0 1px 0 rgba(247, 233, 178, 0.26), 0 16px 40px rgba(0, 0, 0, 0.52)',
      } as unknown as ViewStyle)
    : ({
        shadowColor: '#000000',
        shadowOpacity: 0.42,
        shadowRadius: 20,
        shadowOffset: { width: 0, height: 10 },
        elevation: 10,
      } as ViewStyle);

export const glassCard: ViewStyle = {
  backgroundColor: 'rgba(43, 23, 18, 0.56)',
  borderRadius: 24,
  borderWidth: 1,
  borderColor: 'rgba(247, 233, 178, 0.20)',
  ...webGlassCard,
};

export const glassCardDark: ViewStyle = {
  backgroundColor: 'rgba(107, 61, 36, 0.48)',
  borderRadius: 999,
  borderWidth: 1,
  borderColor: 'rgba(247, 233, 178, 0.26)',
  ...webGlassDark,
};

export const glassPill: ViewStyle = {
  backgroundColor: 'rgba(43, 23, 18, 0.62)',
  borderRadius: 999,
  borderWidth: 1,
  borderColor: 'rgba(247, 233, 178, 0.20)',
  ...webGlassCard,
};

export const glassPillActive: ViewStyle = {
  backgroundColor: '#F99333',
  borderRadius: 999,
  borderWidth: 1,
  borderColor: 'rgba(255, 248, 225, 0.55)',
  ...(Platform.OS === 'web'
    ? ({
        boxShadow: 'inset 0 1px 0 rgba(255,255,255,0.38), 0 6px 20px rgba(249,147,51,0.42)',
      } as unknown as ViewStyle)
    : {}),
};

export const glassModal: ViewStyle = {
  backgroundColor: 'rgba(28, 15, 11, 0.90)',
  borderRadius: 30,
  borderWidth: 1.2,
  borderColor: 'rgba(247, 233, 178, 0.24)',
  ...webGlassModal,
};

export const glassInput: ViewStyle = {
  backgroundColor: 'rgba(20, 11, 8, 0.72)',
  borderRadius: 16,
  borderWidth: 1,
  borderColor: 'rgba(247, 233, 178, 0.22)',
};

export const glassDock: ViewStyle = {
  backgroundColor: 'rgba(28, 15, 11, 0.72)',
  borderRadius: 32,
  borderWidth: 1.2,
  borderColor: 'rgba(247, 233, 178, 0.22)',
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
