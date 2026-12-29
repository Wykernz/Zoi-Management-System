import React, { useEffect } from 'react';
import { Platform, StyleSheet, View } from 'react-native';
import Animated, {
  Easing,
  ReduceMotion,
  cancelAnimation,
  useAnimatedStyle,
  useSharedValue,
  withRepeat,
  withTiming,
} from 'react-native-reanimated';

interface Props {
  children: React.ReactNode;
}

const SINE_EASE = Easing.inOut(Easing.sin);

export function AnimatedBlueBackground({ children }: Props) {
  // 1.5x lively fluid sinusoidal drift (4.5s – 7.5s per cycle)
  const orb1X = useSharedValue(-38);
  const orb1Y = useSharedValue(-24);
  const orb1S = useSharedValue(1);
  const orb1O = useSharedValue(0.85);

  const orb2X = useSharedValue(42);
  const orb2Y = useSharedValue(28);
  const orb2S = useSharedValue(0.95);
  const orb2O = useSharedValue(0.75);

  const orb3X = useSharedValue(-24);
  const orb3Y = useSharedValue(34);
  const orb3S = useSharedValue(1.06);
  const orb3O = useSharedValue(0.7);

  const orb4X = useSharedValue(30);
  const orb4Y = useSharedValue(-30);
  const orb4S = useSharedValue(0.92);
  const orb4O = useSharedValue(0.82);

  useEffect(() => {
    const cfg = (duration: number) => ({
      duration,
      easing: SINE_EASE,
      reduceMotion: ReduceMotion.System,
    });

    // Electric Sapphire (~5.2s cycle)
    orb1X.value = withRepeat(withTiming(46, cfg(5200)), -1, true);
    orb1Y.value = withRepeat(withTiming(56, cfg(6400)), -1, true);
    orb1S.value = withRepeat(withTiming(1.18, cfg(5800)), -1, true);
    orb1O.value = withRepeat(withTiming(1, cfg(4600)), -1, true);

    // Soft Baby-Blue (~6.2s cycle)
    orb2X.value = withRepeat(withTiming(-52, cfg(6200)), -1, true);
    orb2Y.value = withRepeat(withTiming(-38, cfg(5400)), -1, true);
    orb2S.value = withRepeat(withTiming(1.14, cfg(6800)), -1, true);
    orb2O.value = withRepeat(withTiming(0.96, cfg(5000)), -1, true);

    // Ice-Cyan Highlight (~4.8s cycle)
    orb3X.value = withRepeat(withTiming(38, cfg(4800)), -1, true);
    orb3Y.value = withRepeat(withTiming(-48, cfg(7200)), -1, true);
    orb3S.value = withRepeat(withTiming(0.88, cfg(5600)), -1, true);
    orb3O.value = withRepeat(withTiming(0.95, cfg(4500)), -1, true);

    // Deep Royal Indigo (~7.2s cycle)
    orb4X.value = withRepeat(withTiming(-40, cfg(7200)), -1, true);
    orb4Y.value = withRepeat(withTiming(44, cfg(6000)), -1, true);
    orb4S.value = withRepeat(withTiming(1.2, cfg(7500)), -1, true);
    orb4O.value = withRepeat(withTiming(1, cfg(6200)), -1, true);

    return () => {
      cancelAnimation(orb1X);
      cancelAnimation(orb1Y);
      cancelAnimation(orb1S);
      cancelAnimation(orb1O);
      cancelAnimation(orb2X);
      cancelAnimation(orb2Y);
      cancelAnimation(orb2S);
      cancelAnimation(orb2O);
      cancelAnimation(orb3X);
      cancelAnimation(orb3Y);
      cancelAnimation(orb3S);
      cancelAnimation(orb3O);
      cancelAnimation(orb4X);
      cancelAnimation(orb4Y);
      cancelAnimation(orb4S);
      cancelAnimation(orb4O);
    };
  }, [
    orb1X, orb1Y, orb1S, orb1O,
    orb2X, orb2Y, orb2S, orb2O,
    orb3X, orb3Y, orb3S, orb3O,
    orb4X, orb4Y, orb4S, orb4O,
  ]);

  const style1 = useAnimatedStyle(() => ({
    opacity: orb1O.value,
    transform: [
      { translateX: orb1X.value },
      { translateY: orb1Y.value },
      { scale: orb1S.value },
    ],
  }));

  const style2 = useAnimatedStyle(() => ({
    opacity: orb2O.value,
    transform: [
      { translateX: orb2X.value },
      { translateY: orb2Y.value },
      { scale: orb2S.value },
    ],
  }));

  const style3 = useAnimatedStyle(() => ({
    opacity: orb3O.value,
    transform: [
      { translateX: orb3X.value },
      { translateY: orb3Y.value },
      { scale: orb3S.value },
    ],
  }));

  const style4 = useAnimatedStyle(() => ({
    opacity: orb4O.value,
    transform: [
      { translateX: orb4X.value },
      { translateY: orb4Y.value },
      { scale: orb4S.value },
    ],
  }));

  return (
    <View style={styles.root}>
      {/* Non-interactive GPU-composited Midnight Sapphire aurora backdrop */}
      <View pointerEvents="none" style={styles.bgLayer}>
        <View style={styles.deepNavyTint} />
        <Animated.View style={[styles.orb, styles.orbSapphire, style1]} />
        <Animated.View style={[styles.orb, styles.orbBabyBlue, style2]} />
        <Animated.View style={[styles.orb, styles.orbIceCyan, style3]} />
        <Animated.View style={[styles.orb, styles.orbRoyalIndigo, style4]} />
        <View style={styles.vignette} />
      </View>

      <View style={styles.content}>{children}</View>
    </View>
  );
}

const orbBlur =
  Platform.OS === 'web'
    ? ({
        filter: 'blur(72px)',
        willChange: 'transform, opacity',
      } as any)
    : {};

const styles = StyleSheet.create({
  root: {
    flex: 1,
    backgroundColor: '#050914',
  },
  bgLayer: {
    ...StyleSheet.absoluteFillObject,
    overflow: 'hidden',
    backgroundColor: '#050914',
  },
  deepNavyTint: {
    position: 'absolute',
    top: 0,
    left: 0,
    right: 0,
    height: '62%',
    backgroundColor: '#0A1328',
    opacity: 0.78,
  },
  orb: {
    position: 'absolute',
    borderRadius: 999,
    ...orbBlur,
  },
  // Electric Sapphire
  orbSapphire: {
    width: 340,
    height: 340,
    top: -60,
    left: -70,
    backgroundColor: 'rgba(37, 99, 235, 0.30)',
  },
  // Soft Baby-Blue
  orbBabyBlue: {
    width: 320,
    height: 320,
    top: '28%',
    right: -90,
    backgroundColor: 'rgba(96, 165, 250, 0.22)',
  },
  // Ice-Cyan Highlight
  orbIceCyan: {
    width: 260,
    height: 260,
    bottom: '16%',
    left: '14%',
    backgroundColor: 'rgba(147, 197, 253, 0.16)',
  },
  // Deep Royal Indigo
  orbRoyalIndigo: {
    width: 380,
    height: 380,
    bottom: -110,
    right: -60,
    backgroundColor: 'rgba(30, 58, 138, 0.28)',
  },
  vignette: {
    ...StyleSheet.absoluteFillObject,
    backgroundColor: 'rgba(5, 9, 20, 0.22)',
  },
  content: {
    flex: 1,
  },
});
