import { Platform, Vibration } from 'react-native';

/**
 * Lightweight, zero-dependency haptic feedback helpers for native iOS/Android.
 * Safely no-ops on Web/Safari PWA where Vibration is unavailable or unsupported.
 */
export function hapticLight(): void {
  if (Platform.OS === 'web') return;
  try {
    Vibration.vibrate(10);
  } catch {
    // Ignore on devices without vibration hardware
  }
}

export function hapticMedium(): void {
  if (Platform.OS === 'web') return;
  try {
    Vibration.vibrate(18);
  } catch {
    // Ignore on devices without vibration hardware
  }
}

export function hapticSuccess(): void {
  if (Platform.OS === 'web') return;
  try {
    Vibration.vibrate([0, 12, 40, 18]);
  } catch {
    // Ignore on devices without vibration hardware
  }
}
