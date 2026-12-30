import React, { useEffect } from 'react';
import { StyleSheet, View } from 'react-native';
import Animated, {
  Easing,
  ReduceMotion,
  cancelAnimation,
  useAnimatedStyle,
  useReducedMotion,
  useSharedValue,
  withRepeat,
  withTiming,
} from 'react-native-reanimated';

interface Props {
  children: React.ReactNode;
}

const SINE_EASE = Easing.inOut(Easing.sin);

function LayeredOrb({
  size,
  outerColor,
  midColor,
  coreColor,
  style,
  animatedStyle,
}: {
  size: number;
  outerColor: string;
  midColor: string;
  coreColor: string;
  style: any;
  animatedStyle: any;
}) {
  const midSize = size * 0.66;
  const coreSize = size * 0.36;
  return (
    <Animated.View
      style={[
        styles.orbBase,
        {
          width: size,
          height: size,
          borderRadius: size / 2,
          backgroundColor: outerColor,
        },
        style,
        animatedStyle,
      ]}
    >
      <View
        style={{
          width: midSize,
          height: midSize,
          borderRadius: midSize / 2,
          backgroundColor: midColor,
          alignItems: 'center',
          justifyContent: 'center',
        }}
      >
        <View
          style={{
            width: coreSize,
            height: coreSize,
            borderRadius: coreSize / 2,
            backgroundColor: coreColor,
          }}
        />
      </View>
    </Animated.View>
  );
}

/**
 * Warm Patisserie Espresso & Brioche Amber ambient background
 * inspired by the Bakery Management System Figma palette (#140B08 / #6B3D24 / #F99333 / #F7E9B2).
 * Respects system reduced-motion settings automatically.
 */
export function AnimatedBlueBackground({ children }: Props) {
  const reducedMotion = useReducedMotion();
  const orb1X = useSharedValue(-75);
  const orb1Y = useSharedValue(-35);
  const orb1S = useSharedValue(0.95);
  const orb1O = useSharedValue(0.75);

  const orb2X = useSharedValue(70);
  const orb2Y = useSharedValue(40);
  const orb2S = useSharedValue(0.92);
  const orb2O = useSharedValue(0.72);

  const orb3X = useSharedValue(-50);
  const orb3Y = useSharedValue(65);
  const orb3S = useSharedValue(1.06);
  const orb3O = useSharedValue(0.68);

  const orb4X = useSharedValue(60);
  const orb4Y = useSharedValue(-50);
  const orb4S = useSharedValue(0.94);
  const orb4O = useSharedValue(0.78);

  useEffect(() => {
    if (reducedMotion) return;

    const cfg = (duration: number) => ({
      duration,
      easing: SINE_EASE,
      reduceMotion: ReduceMotion.System,
    });

    orb1X.value = withRepeat(withTiming(85, cfg(5600)), -1, true);
    orb1Y.value = withRepeat(withTiming(95, cfg(6400)), -1, true);
    orb1S.value = withRepeat(withTiming(1.18, cfg(5800)), -1, true);
    orb1O.value = withRepeat(withTiming(0.96, cfg(5200)), -1, true);

    orb2X.value = withRepeat(withTiming(-85, cfg(6200)), -1, true);
    orb2Y.value = withRepeat(withTiming(-75, cfg(5400)), -1, true);
    orb2S.value = withRepeat(withTiming(1.15, cfg(6600)), -1, true);
    orb2O.value = withRepeat(withTiming(0.94, cfg(5000)), -1, true);

    orb3X.value = withRepeat(withTiming(75, cfg(5400)), -1, true);
    orb3Y.value = withRepeat(withTiming(-85, cfg(6800)), -1, true);
    orb3S.value = withRepeat(withTiming(0.88, cfg(5600)), -1, true);
    orb3O.value = withRepeat(withTiming(0.9, cfg(4900)), -1, true);

    orb4X.value = withRepeat(withTiming(-75, cfg(7200)), -1, true);
    orb4Y.value = withRepeat(withTiming(80, cfg(6000)), -1, true);
    orb4S.value = withRepeat(withTiming(1.2, cfg(7400)), -1, true);
    orb4O.value = withRepeat(withTiming(0.96, cfg(6100)), -1, true);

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
    reducedMotion,
    orb1X, orb1Y, orb1S, orb1O,
    orb2X, orb2Y, orb2S, orb2O,
    orb3X, orb3Y, orb3S, orb3O,
    orb4X, orb4Y, orb4S, orb4O,
  ]);

  const style1 = useAnimatedStyle(() => ({
    opacity: orb1O.value,
    transform: [{ translateX: orb1X.value }, { translateY: orb1Y.value }, { scale: orb1S.value }],
  }));

  const style2 = useAnimatedStyle(() => ({
    opacity: orb2O.value,
    transform: [{ translateX: orb2X.value }, { translateY: orb2Y.value }, { scale: orb2S.value }],
  }));

  const style3 = useAnimatedStyle(() => ({
    opacity: orb3O.value,
    transform: [{ translateX: orb3X.value }, { translateY: orb3Y.value }, { scale: orb3S.value }],
  }));

  const style4 = useAnimatedStyle(() => ({
    opacity: orb4O.value,
    transform: [{ translateX: orb4X.value }, { translateY: orb4Y.value }, { scale: orb4S.value }],
  }));

  return (
    <View style={styles.root}>
      <View pointerEvents="none" style={styles.bgLayer}>
        <View style={styles.upperEspresso} />
        <LayeredOrb
          size={360}
          outerColor="rgba(249, 147, 51, 0.14)"
          midColor="rgba(249, 147, 51, 0.24)"
          coreColor="rgba(255, 168, 76, 0.30)"
          style={{ top: -80, left: -90 }}
          animatedStyle={style1}
        />
        <LayeredOrb
          size={340}
          outerColor="rgba(247, 233, 178, 0.10)"
          midColor="rgba(247, 233, 178, 0.16)"
          coreColor="rgba(255, 246, 214, 0.22)"
          style={{ top: '26%', right: -100 }}
          animatedStyle={style2}
        />
        <LayeredOrb
          size={290}
          outerColor="rgba(194, 65, 12, 0.12)"
          midColor="rgba(234, 88, 12, 0.18)"
          coreColor="rgba(249, 147, 51, 0.24)"
          style={{ bottom: '18%', left: -35 }}
          animatedStyle={style3}
        />
        <LayeredOrb
          size={400}
          outerColor="rgba(107, 61, 36, 0.20)"
          midColor="rgba(138, 78, 44, 0.28)"
          coreColor="rgba(180, 105, 58, 0.26)"
          style={{ bottom: -120, right: -80 }}
          animatedStyle={style4}
        />
      </View>

      <View style={styles.content}>{children}</View>
    </View>
  );
}

const styles = StyleSheet.create({
  root: {
    flex: 1,
    backgroundColor: '#140B08',
  },
  bgLayer: {
    ...StyleSheet.absoluteFillObject,
    overflow: 'hidden',
    backgroundColor: '#140B08',
  },
  upperEspresso: {
    position: 'absolute',
    top: 0,
    left: 0,
    right: 0,
    height: '62%',
    backgroundColor: '#24140E',
    opacity: 0.78,
  },
  orbBase: {
    position: 'absolute',
    alignItems: 'center',
    justifyContent: 'center',
  },
  content: {
    flex: 1,
    backgroundColor: 'transparent',
  },
});
