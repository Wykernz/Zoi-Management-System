import React, { useRef } from 'react';
import {
  ActivityIndicator,
  Animated,
  Platform,
  Pressable,
  StyleSheet,
  Text,
  type ViewStyle,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { motion, theme } from '@/theme';

export type AppButtonVariant = 'primary' | 'secondary' | 'outline' | 'ghost' | 'destructive' | 'icon';

interface Props {
  label?: string;
  onPress: () => void | Promise<void>;
  variant?: AppButtonVariant;
  icon?: React.ComponentProps<typeof Ionicons>['name'];
  iconColor?: string;
  loading?: boolean;
  disabled?: boolean;
  fullWidth?: boolean;
  compact?: boolean;
  accessibilityLabel?: string;
  style?: ViewStyle;
}

export function AppButton({
  label,
  onPress,
  variant = 'primary',
  icon,
  iconColor,
  loading = false,
  disabled = false,
  fullWidth = false,
  compact = false,
  accessibilityLabel,
  style,
}: Props) {
  const scale = useRef(new Animated.Value(1)).current;
  const opacity = useRef(new Animated.Value(1)).current;
  const busyRef = useRef(false);

  const isDisabled = disabled || loading;

  const animateTo = (nextScale: number, nextOpacity: number) => {
    Animated.parallel([
      Animated.spring(scale, {
        toValue: nextScale,
        damping: motion.spring.damping,
        stiffness: motion.spring.stiffness,
        mass: motion.spring.mass,
        useNativeDriver: Platform.OS !== 'web',
      }),
      Animated.timing(opacity, {
        toValue: nextOpacity,
        duration: 180,
        useNativeDriver: Platform.OS !== 'web',
      }),
    ]).start();
  };

  const handlePress = () => {
    if (isDisabled || busyRef.current) return;
    const res = onPress();
    if (res && typeof (res as Promise<void>).finally === 'function') {
      busyRef.current = true;
      (res as Promise<void>).finally(() => {
        busyRef.current = false;
      });
    }
  };

  const isIconOnly = variant === 'icon';
  const fg =
    iconColor ??
    (variant === 'primary' || variant === 'destructive'
      ? '#FFFFFF'
      : variant === 'ghost'
        ? theme.accent
        : theme.ink);

  return (
    <Animated.View
      style={[
        { transform: [{ scale }], opacity: isDisabled ? 0.52 : opacity },
        fullWidth && { width: '100%' },
      ]}
    >
      <Pressable
        onPress={handlePress}
        onPressIn={() => !isDisabled && animateTo(0.96, 0.86)}
        onPressOut={() => animateTo(1, 1)}
        disabled={isDisabled}
        accessibilityRole="button"
        accessibilityLabel={accessibilityLabel ?? label}
        accessibilityState={{ disabled: isDisabled, busy: loading }}
        style={[
          styles.base,
          compact ? styles.compact : styles.regular,
          isIconOnly && styles.iconOnly,
          variant === 'primary' && styles.primary,
          variant === 'secondary' && styles.secondary,
          variant === 'outline' && styles.outline,
          variant === 'ghost' && styles.ghost,
          variant === 'destructive' && styles.destructive,
          variant === 'icon' && styles.iconBg,
          style,
        ]}
      >
        {loading ? (
          <ActivityIndicator size="small" color={fg} />
        ) : (
          <>
            {icon ? <Ionicons name={icon} size={isIconOnly ? 19 : 16} color={fg} /> : null}
            {!isIconOnly && label ? (
              <Text
                numberOfLines={1}
                style={[
                  styles.label,
                  compact && styles.labelCompact,
                  { color: fg },
                ]}
              >
                {label}
              </Text>
            ) : null}
          </>
        )}
      </Pressable>
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  base: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 7,
    borderRadius: 999,
    minHeight: 44,
    minWidth: 44,
  },
  regular: {
    paddingHorizontal: 18,
    paddingVertical: 11,
  },
  compact: {
    paddingHorizontal: 13,
    paddingVertical: 8,
  },
  iconOnly: {
    width: 44,
    height: 44,
    paddingHorizontal: 0,
    paddingVertical: 0,
  },
  primary: {
    backgroundColor: theme.primary,
    borderWidth: 1,
    borderColor: 'rgba(255, 255, 255, 0.22)',
    ...(Platform.OS === 'web'
      ? ({
          boxShadow: 'inset 0 1px 0 rgba(255,255,255,0.28), 0 6px 18px rgba(0,0,0,0.18)',
          cursor: 'pointer',
        } as any)
      : {}),
  },
  secondary: {
    backgroundColor: 'rgba(10, 10, 12, 0.08)',
    borderWidth: 1,
    borderColor: 'rgba(10, 10, 12, 0.12)',
  },
  outline: {
    backgroundColor: 'rgba(255, 255, 255, 0.68)',
    borderWidth: 1,
    borderColor: 'rgba(15, 23, 42, 0.14)',
  },
  ghost: {
    backgroundColor: 'transparent',
  },
  destructive: {
    backgroundColor: theme.danger,
    borderWidth: 1,
    borderColor: 'rgba(255, 255, 255, 0.22)',
  },
  iconBg: {
    backgroundColor: 'rgba(15, 23, 42, 0.06)',
    borderWidth: 1,
    borderColor: 'rgba(255, 255, 255, 0.65)',
  },
  label: {
    fontSize: 14,
    fontWeight: '600',
    letterSpacing: -0.2,
  },
  labelCompact: {
    fontSize: 12,
  },
});
