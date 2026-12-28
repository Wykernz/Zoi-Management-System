import React from 'react';
import { Platform, StyleSheet, View } from 'react-native';
import { theme } from '@/theme';

interface Props {
  children: React.ReactNode;
  variant?: 'tab' | 'hero';
}

export function LiquidBackdrop({ children, variant = 'tab' }: Props) {
  const isHero = variant === 'hero';
  return (
    <View style={styles.root}>
      {/* Top obsidian stage (inspired by iOS 26 Liquid Glass Figma frame) */}
      <View
        pointerEvents="none"
        style={[
          styles.stage,
          isHero ? styles.stageHero : styles.stageTab,
        ]}
      >
        {/* Top white neon edge bar */}
        <View style={styles.neonBar} />
        {/* Soft spotlight glow */}
        <View
          style={[
            styles.glowOuter,
            isHero ? styles.glowHeroOuter : styles.glowTabOuter,
          ]}
        />
        <View
          style={[
            styles.glowInner,
            isHero ? styles.glowHeroInner : styles.glowTabInner,
          ]}
        />
        {/* Decorative floating glass orb accents for hero */}
        {isHero ? (
          <>
            <View style={styles.orbSmall} />
            <View style={styles.orbLarge} />
          </>
        ) : null}
      </View>

      <View style={styles.content}>{children}</View>
    </View>
  );
}

const webBlurSoft =
  Platform.OS === 'web'
    ? ({
        filter: 'blur(48px)',
        pointerEvents: 'none',
      } as any)
    : {};

const webBlurTight =
  Platform.OS === 'web'
    ? ({
        filter: 'blur(28px)',
        pointerEvents: 'none',
      } as any)
    : {};

const styles = StyleSheet.create({
  root: {
    flex: 1,
    backgroundColor: theme.bg,
  },
  stage: {
    position: 'absolute',
    top: 0,
    left: 0,
    right: 0,
    backgroundColor: theme.stageDark,
    overflow: 'hidden',
    alignItems: 'center',
  },
  stageTab: {
    height: 176,
    borderBottomLeftRadius: 28,
    borderBottomRightRadius: 28,
  },
  stageHero: {
    height: '52%',
    borderBottomLeftRadius: 0,
    borderBottomRightRadius: 0,
  },
  neonBar: {
    position: 'absolute',
    top: 0,
    width: '62%',
    maxWidth: 420,
    height: 4,
    backgroundColor: '#E5E7EB',
    borderBottomLeftRadius: 6,
    borderBottomRightRadius: 6,
    ...(Platform.OS === 'web'
      ? ({ boxShadow: '0 0 28px 6px rgba(255,255,255,0.55)' } as any)
      : {}),
  },
  glowOuter: {
    position: 'absolute',
    top: -40,
    width: '86%',
    maxWidth: 560,
    borderRadius: 999,
    backgroundColor: 'rgba(255, 255, 255, 0.14)',
    ...webBlurSoft,
  },
  glowTabOuter: {
    height: 150,
  },
  glowHeroOuter: {
    height: 300,
  },
  glowInner: {
    position: 'absolute',
    top: -18,
    width: '60%',
    maxWidth: 380,
    borderRadius: 999,
    backgroundColor: 'rgba(255, 255, 255, 0.28)',
    ...webBlurTight,
  },
  glowTabInner: {
    height: 78,
  },
  glowHeroInner: {
    height: 130,
  },
  orbSmall: {
    position: 'absolute',
    top: 112,
    right: '18%',
    width: 34,
    height: 34,
    borderRadius: 17,
    backgroundColor: 'rgba(255,255,255,0.08)',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.22)',
  },
  orbLarge: {
    position: 'absolute',
    top: 134,
    right: '14%',
    width: 56,
    height: 56,
    borderRadius: 28,
    backgroundColor: 'rgba(255,255,255,0.05)',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.16)',
  },
  content: {
    flex: 1,
  },
});
