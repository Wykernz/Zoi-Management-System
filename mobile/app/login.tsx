import React, { useState } from 'react';
import {
  Image,
  KeyboardAvoidingView,
  Platform,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useRouter } from 'expo-router';
import { useAuth } from '@/auth/AuthContext';
import { LiquidBackdrop } from '@/components/LiquidBackdrop';
import { AppButton } from '@/components/AppButton';
import { glassCardDark, glassInput, glassModal, theme } from '@/theme';

export default function LoginScreen() {
  const { login } = useAuth();
  const router = useRouter();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const handleLogin = async () => {
    if (!email.trim() || !password) {
      setError('Please enter your email and password.');
      return;
    }
    setBusy(true);
    setError(null);
    try {
      await login(email, password);
      router.replace('/(tabs)');
    } catch (err: any) {
      setError(err?.message || 'Unable to connect right now. You can continue offline anytime.');
    } finally {
      setBusy(false);
    }
  };

  return (
    <LiquidBackdrop variant="hero">
      <SafeAreaView style={{ flex: 1 }} edges={['top', 'bottom']}>
        <KeyboardAvoidingView
          behavior={Platform.OS === 'ios' ? 'padding' : undefined}
          style={{ flex: 1 }}
        >
          <ScrollView
            contentContainerStyle={styles.root}
            keyboardShouldPersistTaps="handled"
            showsVerticalScrollIndicator={false}
          >
            <View style={styles.heroHeader}>
          <Image source={require('../assets/logo.png')} style={styles.heroLogo} />
          <Text style={styles.heroEyebrow}>Patisserie de Zoi</Text>
          <Text style={styles.heroTitle}>Cloud Sync</Text>
          <Text style={styles.heroTag}>Optional Backup &amp; Multi-Device Sync</Text>
        </View>

        <View style={styles.card}>
          {error ? (
            <View style={styles.errorBox}>
              <Text style={styles.errorText}>{error}</Text>
            </View>
          ) : null}

          <Text style={styles.label}>Email Address</Text>
          <TextInput
            value={email}
            onChangeText={setEmail}
            autoCapitalize="none"
            keyboardType="email-address"
            placeholder="zoiebernate@gmail.com"
            placeholderTextColor={theme.muted}
            style={styles.input}
          />

          <Text style={styles.label}>Password</Text>
          <TextInput
            value={password}
            onChangeText={setPassword}
            secureTextEntry
            placeholder="Enter your password"
            placeholderTextColor={theme.muted}
            style={styles.input}
            onSubmitEditing={handleLogin}
          />

          <View style={{ marginTop: 20, gap: 10 }}>
            <AppButton
              label="Connect Cloud Sync"
              icon="cloud-upload-outline"
              onPress={handleLogin}
              loading={busy}
              fullWidth
            />
            <AppButton
              label="Continue Offline (Local Only)"
              variant="outline"
              onPress={() => router.replace('/(tabs)')}
              disabled={busy}
              fullWidth
            />
          </View>

          <Text style={styles.hint}>
            Internet is completely optional. All your orders, products, customers, expenses, and photos stay saved locally on this device.
          </Text>
        </View>

        <View style={styles.footer}>
          <Text style={styles.footerSub}>Patisserie de Zoi</Text>
          <Text style={styles.footerBrand}>Local-First · iOS 26 Edition</Text>
        </View>
          </ScrollView>
        </KeyboardAvoidingView>
      </SafeAreaView>
    </LiquidBackdrop>
  );
}

const styles = StyleSheet.create({
  root: {
    flexGrow: 1,
    alignItems: 'center',
    justifyContent: 'center',
    padding: 20,
  },
  heroHeader: {
    alignItems: 'center',
    marginBottom: 24,
  },
  heroLogo: {
    width: 88,
    height: 88,
    borderRadius: 44,
    backgroundColor: '#FFFFFF',
    borderWidth: 2,
    borderColor: 'rgba(255, 255, 255, 0.85)',
    marginBottom: 12,
  },
  heroEyebrow: {
    fontSize: 22,
    fontWeight: '600',
    color: '#FFFFFF',
    letterSpacing: -0.4,
  },
  heroTitle: {
    fontSize: 40,
    fontWeight: '500',
    color: 'rgba(255, 255, 255, 0.72)',
    letterSpacing: -1.1,
    marginTop: 2,
  },
  heroTag: {
    ...glassCardDark,
    marginTop: 10,
    paddingHorizontal: 14,
    paddingVertical: 5,
    fontSize: 11,
    fontWeight: '600',
    color: 'rgba(255, 255, 255, 0.88)',
    overflow: 'hidden',
  },
  card: {
    ...glassModal,
    width: '100%',
    maxWidth: 400,
    padding: 26,
  },
  errorBox: {
    backgroundColor: theme.dangerSoft,
    borderColor: 'rgba(220, 38, 38, 0.25)',
    borderWidth: 1,
    borderRadius: 16,
    padding: 10,
    marginBottom: 12,
  },
  errorText: {
    color: theme.danger,
    fontSize: 12,
    fontWeight: '600',
  },
  label: {
    fontSize: 12,
    fontWeight: '600',
    color: theme.ink,
    marginBottom: 6,
    marginTop: 8,
  },
  input: {
    ...glassInput,
    paddingHorizontal: 14,
    paddingVertical: 12,
    fontSize: 14,
    color: theme.ink,
  },
  hint: {
    marginTop: 14,
    fontSize: 11,
    color: theme.muted,
    textAlign: 'center',
    lineHeight: 16,
  },
  footer: {
    marginTop: 24,
    alignItems: 'center',
  },
  footerSub: {
    fontSize: 11,
    color: 'rgba(191, 219, 254, 0.62)',
    fontWeight: '500',
  },
  footerBrand: {
    fontSize: 14,
    color: theme.ink,
    fontWeight: '600',
    marginTop: 2,
  },
});
