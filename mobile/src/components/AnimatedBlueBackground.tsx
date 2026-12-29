import React, { useEffect } from 'react';
import { StyleSheet, View } from 'react-native';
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

export function AnimatedBlueBackground({ children }: Props) {
  // 1.5x lively fluid sinusoidal drift (4.5s – 7.2s per cycle), ReduceMotion.Never for testing
  const orb1X = useSharedValue(-80);
  const orb1Y = useSharedValue(-40);
  const orb1S = useSharedValue(0.95);
  const orb1O = useSharedValue(0.8);

  const orb2X = useSharedValue(75);
  const orb2Y = useSharedValue(45);
  const orb2S = useSharedValue(0.9);
  const orb2O = useSharedValue(0.75);

  const orb3X = useSharedValue(-55);
  const orb3Y = useSharedValue(70);
  const orb3S = useSharedValue(1.08);
  const orb3O = useSharedValue(0.72);

  const orb4X = useSharedValue(65);
  const orb4Y = useSharedValue(-55);
  const orb4S = useSharedValue(0.92);
  const orb4O = useSharedValue(0.82);

  useEffect(() => {
    const cfg = (duration: number) => ({
      duration,
      easing: SINE_EASE,
      reduceMotion: ReduceMotion.Never,
    });

    // Electric Sapphire (~4.8s cycle)
    orb1X.value = withRepeat(withTiming(95, cfg(4800)), -1, true);
    orb1Y.value = withRepeat(withTiming(110, cfg(5900)), -1, true);
    orb1S.value = withRepeat(withTiming(1.22, cfg(5400)), -1, true);
    orb1O.value = withRepeat(withTiming(1, cfg(4500)), -1, true);

    // Soft Baby-Blue (~5.8s cycle)
    orb2X.value = withRepeat(withTiming(-95, cfg(5800)), -1, true);
    orb2Y.value = withRepeat(withTiming(-85, cfg(5000)), -1, true);
    orb2S.value = withRepeat(withTiming(1.18, cfg(6200)), -1, true);
    orb2O.value = withRepeat(withTiming(1, cfg(4700)), -1, true);

    // Ice-Cyan Highlight (~4.6s cycle)
    orb3X.value = withRepeat(withTiming(85, cfg(4600)), -1, true);
    orb3Y.value = withRepeat(withTiming(-95, cfg(6500)), -1, true);
    orb3S.value = withRepeat(withTiming(0.86, cfg(5200)), -1, true);
    orb3O.value = withRepeat(withTiming(0.98, cfg(4500)), -1, true);

    // Deep Royal Indigo (~7.0s cycle)
    orb4X.value = withRepeat(withTiming(-80, cfg(7000)), -1, true);
    orb4Y.value = withRepeat(withTiming(90, cfg(5600)), -1, true);
    orb4S.value = withRepeat(withTiming(1.24, cfg(7200)), -1, true);
    orb4O.value = withRepeat(withTiming(1, cfg(5800)), -1, true);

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
        <View style={styles.upperNavy} />
        <LayeredOrb
          size={360}
          outerColor="rgba(37, 99, 235, 0.14)"
          midColor="rgba(37, 99, 235, 0.28)"
          coreColor="rgba(59, 130, 246, 0.36)"
          style={{ top: -80, left: -90 }}
          animatedStyle={style1}
        />
        <LayeredOrb
          size={330}
          outerColor="rgba(96, 165, 250, 0.12)"
          midColor="rgba(96, 165, 250, 0.22)"
          coreColor="rgba(147, 197, 253, 0.28)"
          style={{ top: '26%', right: -100 }}
          animatedStyle={style2}
        />
        <LayeredOrb
          size={280}
          outerColor="rgba(56, 189, 248, 0.10)"
          midColor="rgba(147, 197, 253, 0.18)"
          coreColor="rgba(186, 230, 253, 0.24)"
          style={{ bottom: '18%', left: -30 }}
          animatedStyle={style3}
        />
        <LayeredOrb
          size={400}
          outerColor="rgba(30, 58, 138, 0.16)"
          midColor="rgba(30, 64, 175, 0.30)"
          coreColor="rgba(37, 99, 235, 0.34)"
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
    backgroundColor: '#050914',
  },
  bgLayer: {
    ...StyleSheet.absoluteFillObject,
    overflow: 'hidden',
    backgroundColor: '#050914',
  },
  upperNavy: {
    position: 'absolute',
    top: 0,
    left: 0,
    right: 0,
    height: '62%',
    backgroundColor: '#0A1328',
    opacity: 0.72,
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
