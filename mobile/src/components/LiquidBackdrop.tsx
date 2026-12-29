import React from 'react';
import { StyleSheet, View } from 'react-native';
import { useIsFocused } from '@react-navigation/native';

interface Props {
  children: React.ReactNode;
  variant?: 'tab' | 'hero';
}

// RootLayout mounts <AnimatedBlueBackground> once across the entire app.
// Hide unfocused tab scenes so transparent screens never stack/pile up behind the active tab.
export function LiquidBackdrop({ children }: Props) {
  const isFocused = useIsFocused();

  return (
    <View
      pointerEvents={isFocused ? 'auto' : 'none'}
      style={[styles.transparent, !isFocused && styles.hidden]}
    >
      {children}
    </View>
  );
}

const styles = StyleSheet.create({
  transparent: {
    flex: 1,
    backgroundColor: 'transparent',
  },
  hidden: {
    display: 'none',
  },
});
