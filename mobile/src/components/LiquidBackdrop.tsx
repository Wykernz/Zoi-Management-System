import React from 'react';
import { StyleSheet, View } from 'react-native';

interface Props {
  children: React.ReactNode;
  variant?: 'tab' | 'hero';
}

// RootLayout mounts <AnimatedBlueBackground> once across the entire app.
// Keep LiquidBackdrop transparent so screens never obscure the live aurora.
export function LiquidBackdrop({ children }: Props) {
  return <View style={styles.transparent}>{children}</View>;
}

const styles = StyleSheet.create({
  transparent: {
    flex: 1,
    backgroundColor: 'transparent',
  },
});
