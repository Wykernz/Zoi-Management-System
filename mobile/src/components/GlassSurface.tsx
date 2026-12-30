import React from 'react';
import { Platform, StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { BlurView } from 'expo-blur';

interface Props {
  children: React.ReactNode;
  intensity?: number;
  tint?: 'dark' | 'light' | 'default';
  borderRadius?: number;
  style?: StyleProp<ViewStyle>;
  contentStyle?: StyleProp<ViewStyle>;
}

/**
 * Reusable iOS-style frosted glass surface.
 * Uses native `expo-blur` BlurView on iOS/Android and lightweight translucent
 * CSS glass on Web/Safari PWA. Avoid placing inside rapidly scrolling FlatList
 * rows to keep scrolling locked at 60 FPS on iPhone.
 */
export function GlassSurface({
  children,
  intensity = 48,
  tint = 'dark',
  borderRadius = 24,
  style,
  contentStyle,
}: Props) {
  if (Platform.OS === 'web') {
    return (
      <View
        style={[
          styles.webBase,
          { borderRadius },
          style,
        ]}
      >
        <View style={contentStyle}>{children}</View>
      </View>
    );
  }

  return (
    <View style={[styles.nativeOuter, { borderRadius }, style]}>
      <BlurView
        intensity={intensity}
        tint={tint}
        experimentalBlurMethod="dimezisBlurView"
        style={StyleSheet.absoluteFill}
      />
      <View pointerEvents="none" style={[styles.tintOverlay, { borderRadius }]} />
      <View style={contentStyle}>{children}</View>
    </View>
  );
}

const styles = StyleSheet.create({
  webBase: {
    overflow: 'hidden',
    backgroundColor: 'rgba(43, 23, 18, 0.56)',
    borderWidth: 1,
    borderColor: 'rgba(247, 233, 178, 0.22)',
    ...(Platform.OS === 'web'
      ? ({
          backdropFilter: 'blur(26px) saturate(165%)',
          WebkitBackdropFilter: 'blur(26px) saturate(165%)',
          boxShadow: 'inset 0 1px 0 rgba(247, 233, 178, 0.22), 0 12px 32px rgba(0, 0, 0, 0.36)',
        } as unknown as ViewStyle)
      : {}),
  },
  nativeOuter: {
    overflow: 'hidden',
    borderWidth: 1,
    borderColor: 'rgba(247, 233, 178, 0.22)',
    shadowColor: '#000000',
    shadowOpacity: 0.32,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: 8 },
    elevation: 6,
  },
  tintOverlay: {
    ...StyleSheet.absoluteFillObject,
    backgroundColor: 'rgba(34, 18, 13, 0.44)',
  },
});
