import React from 'react';
import { Image, StyleSheet, Text, View } from 'react-native';
import { SyncStatusBar } from './SyncStatusBar';
import { useResponsive } from '@/utils/responsive';

interface Props {
  title: string;
  subtitle?: string;
  right?: React.ReactNode;
}

export function ScreenHeader({ title, subtitle, right }: Props) {
  const { isCompact, contentStyle } = useResponsive();
  return (
    <View style={[styles.container, contentStyle, isCompact && styles.containerCompact]}>
      <View style={styles.brandRow}>
        <Image
          source={require('../../assets/logo.png')}
          style={[styles.logo, isCompact && styles.logoCompact]}
        />
        <View style={styles.textWrap}>
          <Text style={[styles.title, isCompact && styles.titleCompact]} numberOfLines={1}>
            {title}
          </Text>
          {subtitle ? (
            <Text style={styles.subtitle} numberOfLines={1}>
              {subtitle}
            </Text>
          ) : null}
        </View>
      </View>
      <View style={styles.right}>
        <SyncStatusBar />
        {right}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  container: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 10,
    paddingHorizontal: 18,
    paddingTop: 18,
    paddingBottom: 14,
    backgroundColor: 'transparent',
  },
  containerCompact: {
    paddingHorizontal: 12,
    paddingTop: 12,
    paddingBottom: 10,
  },
  logoCompact: {
    width: 32,
    height: 32,
    borderRadius: 16,
  },
  titleCompact: {
    fontSize: 19,
  },
  brandRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    flexShrink: 1,
    minWidth: 0,
  },
  logo: {
    width: 38,
    height: 38,
    borderRadius: 19,
    backgroundColor: '#FFFFFF',
    borderWidth: 1.5,
    borderColor: 'rgba(255, 255, 255, 0.72)',
  },
  textWrap: {
    flexShrink: 1,
    minWidth: 0,
  },
  title: {
    fontSize: 22,
    fontWeight: '700',
    color: '#FFFFFF',
    letterSpacing: -0.5,
  },
  subtitle: {
    fontSize: 12,
    fontWeight: '500',
    color: 'rgba(255, 255, 255, 0.68)',
    marginTop: 1,
  },
  right: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
  },
});
