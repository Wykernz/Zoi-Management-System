import React from 'react';
import { Platform, StyleSheet, View } from 'react-native';
import { Tabs } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { BlurView } from 'expo-blur';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { glassDock } from '@/theme';
import { MAX_DOCK_WIDTH, useResponsive } from '@/utils/responsive';

function FrostedDockBackground() {
  if (Platform.OS === 'web') {
    return <View style={[StyleSheet.absoluteFill, dockStyles.webBg]} />;
  }
  return (
    <View style={[StyleSheet.absoluteFill, dockStyles.nativeBg]}>
      <BlurView
        intensity={55}
        tint="dark"
        experimentalBlurMethod="dimezisBlurView"
        style={StyleSheet.absoluteFill}
      />
      <View style={[StyleSheet.absoluteFill, dockStyles.tintOverlay]} />
    </View>
  );
}

const dockStyles = StyleSheet.create({
  webBg: {
    ...glassDock,
    borderRadius: 32,
  },
  nativeBg: {
    borderRadius: 32,
    overflow: 'hidden',
    borderWidth: 1.2,
    borderColor: 'rgba(247, 233, 178, 0.24)',
  },
  tintOverlay: {
    backgroundColor: 'rgba(28, 15, 11, 0.56)',
  },
});

export default function TabsLayout() {
  const insets = useSafeAreaInsets();
  const { isWidePhoneOrTablet } = useResponsive();
  const bottomOffset = Math.max(10, insets.bottom);

  return (
    <Tabs
      detachInactiveScreens
      screenOptions={{
        headerShown: false,
        freezeOnBlur: true,
        tabBarActiveTintColor: '#F99333',
        tabBarInactiveTintColor: 'rgba(247, 233, 178, 0.62)',
        tabBarBackground: () => <FrostedDockBackground />,
        tabBarStyle: {
          position: 'absolute',
          backgroundColor: 'transparent',
          borderTopWidth: 0,
          ...(isWidePhoneOrTablet
            ? {
                width: MAX_DOCK_WIDTH,
                alignSelf: 'center',
                left: '50%' as any,
                transform: [{ translateX: -MAX_DOCK_WIDTH / 2 }],
              }
            : {
                left: 12,
                right: 12,
              }),
          bottom: bottomOffset,
          height: 64,
          paddingBottom: 8,
          paddingTop: 8,
          elevation: 8,
          borderRadius: 32,
        },
        tabBarLabelStyle: {
          fontSize: 9.5,
          fontWeight: '600',
          letterSpacing: -0.2,
          marginTop: -2,
        },
        tabBarItemStyle: {
          paddingHorizontal: 0,
        },
        sceneStyle: {
          backgroundColor: 'transparent',
        },
      }}
    >
      <Tabs.Screen
        name="index"
        options={{
          title: 'Home',
          tabBarIcon: ({ color, size, focused }) => (
            <Ionicons name={focused ? 'grid' : 'grid-outline'} size={size - 2} color={color} />
          ),
        }}
      />
      <Tabs.Screen
        name="orders"
        options={{
          title: 'Orders',
          tabBarIcon: ({ color, size, focused }) => (
            <Ionicons name={focused ? 'receipt' : 'receipt-outline'} size={size - 2} color={color} />
          ),
        }}
      />
      <Tabs.Screen
        name="products"
        options={{
          title: 'Products',
          tabBarIcon: ({ color, size, focused }) => (
            <Ionicons name={focused ? 'cafe' : 'cafe-outline'} size={size - 2} color={color} />
          ),
        }}
      />
      <Tabs.Screen
        name="customers"
        options={{
          title: 'Clients',
          tabBarIcon: ({ color, size, focused }) => (
            <Ionicons name={focused ? 'people' : 'people-outline'} size={size - 2} color={color} />
          ),
        }}
      />
      <Tabs.Screen
        name="expenses"
        options={{
          title: 'Expenses',
          tabBarIcon: ({ color, size, focused }) => (
            <Ionicons name={focused ? 'wallet' : 'wallet-outline'} size={size - 2} color={color} />
          ),
        }}
      />
      <Tabs.Screen
        name="inventory"
        options={{
          title: 'Stock',
          tabBarIcon: ({ color, size, focused }) => (
            <Ionicons name={focused ? 'cube' : 'cube-outline'} size={size - 2} color={color} />
          ),
        }}
      />
    </Tabs>
  );
}
