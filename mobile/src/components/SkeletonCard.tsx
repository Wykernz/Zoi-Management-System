import React, { useEffect, useRef } from 'react';
import { Animated, Platform, StyleSheet, View } from 'react-native';
import { glassCard } from '@/theme';

export function SkeletonCard({ count = 3 }: { count?: number }) {
  const pulse = useRef(new Animated.Value(0.45)).current;

  useEffect(() => {
    const loop = Animated.loop(
      Animated.sequence([
        Animated.timing(pulse, {
          toValue: 0.9,
          duration: 850,
          useNativeDriver: Platform.OS !== 'web',
        }),
        Animated.timing(pulse, {
          toValue: 0.45,
          duration: 850,
          useNativeDriver: Platform.OS !== 'web',
        }),
      ]),
    );
    loop.start();
    return () => loop.stop();
  }, [pulse]);

  return (
    <View style={styles.stack}>
      {Array.from({ length: count }).map((_, idx) => (
        <Animated.View key={idx} style={[styles.card, { opacity: pulse }]}>
          <View style={styles.row}>
            <View style={styles.thumb} />
            <View style={styles.lines}>
              <View style={[styles.bar, { width: '62%' }]} />
              <View style={[styles.bar, { width: '40%', height: 10 }]} />
              <View style={[styles.bar, { width: '78%', height: 10 }]} />
            </View>
          </View>
        </Animated.View>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  stack: { gap: 12 },
  card: { ...glassCard, padding: 16 },
  row: { flexDirection: 'row', gap: 12, alignItems: 'center' },
  thumb: { width: 52, height: 52, borderRadius: 14, backgroundColor: 'rgba(147, 197, 253, 0.14)' },
  lines: { flex: 1, gap: 8 },
  bar: { height: 13, borderRadius: 999, backgroundColor: 'rgba(147, 197, 253, 0.14)' },
});
