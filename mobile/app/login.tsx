import React, { useState } from 'react';
import {
  ActivityIndicator,
  KeyboardAvoidingView,
  Platform,
  Pressable,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { useAuth } from '@/auth/AuthContext';
import { LiquidBackdrop } from '@/components/LiquidBackdrop';
import { glassCardDark, glassInput, glassModal, theme } from '@/theme';

export default function LoginScreen() {
  const { login } = useAuth();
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
    } catch (err: any) {
      setError(err?.message || 'Unable to sign in. Check your connection and credentials.');
    } finally {
      setBusy(false);
    }
  };

  return (
    <LiquidBackdrop variant="hero">
      <KeyboardAvoidingView
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}
        style={styles.root}
      >
        {/* Hero Title on Obsidian Stage */}
        <View style={styles.heroHeader}>
          <Text style={styles.heroEyebrow}>Patisserie de Zoi</Text>
          <Text style={styles.heroTitle}>Liquid Glass</Text>
          <Text style={styles.heroTag}>Offline-First Bakery &amp; Order Manager</Text>
        </View>

        {/* Floating Frosted Glass Sign-In Sheet straddling horizon */}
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

          <Pressable
            onPress={handleLogin}
            disabled={busy}
            style={({ pressed }) => [styles.button, pressed && { opacity: 0.88 }]}
          >
            {busy ? (
              <ActivityIndicator color="#FFFFFF" />
            ) : (
              <Text style={styles.buttonText}>Sign In</Text>
            )}
          </Pressable>

          <Text style={styles.hint}>
            Works offline in Airplane Mode once signed in and syncs automatically when back online.
          </Text>
        </View>

        <View style={styles.footer}>
          <Text style={styles.footerSub}>Patisserie de Zoi</Text>
          <Text style={styles.footerBrand}>iOS 26 Edition</Text>
        </View>
      </KeyboardAvoidingView>
    </LiquidBackdrop>
  );
}

const styles = StyleSheet.create({
  root: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    padding: 20,
  },
  heroHeader: {
    alignItems: 'center',
    marginBottom: 26,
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
  button: {
    marginTop: 20,
    backgroundColor: theme.primary,
    borderRadius: 999,
    paddingVertical: 14,
    alignItems: 'center',
    borderWidth: 1,
    borderColor: 'rgba(255, 255, 255, 0.2)',
    ...(Platform.OS === 'web'
      ? ({
          boxShadow: 'inset 0 1px 0 rgba(255,255,255,0.28), 0 8px 24px rgba(0,0,0,0.2)',
        } as any)
      : {}),
  },
  buttonText: {
    color: '#FFFFFF',
    fontSize: 15,
    fontWeight: '600',
    letterSpacing: -0.2,
  },
  hint: {
    marginTop: 14,
    fontSize: 11,
    color: theme.muted,
    textAlign: 'center',
    lineHeight: 16,
  },
  footer: {
    marginTop: 28,
    alignItems: 'center',
  },
  footerSub: {
    fontSize: 11,
    color: 'rgba(10, 10, 12, 0.5)',
    fontWeight: '500',
  },
  footerBrand: {
    fontSize: 14,
    color: theme.ink,
    fontWeight: '600',
    marginTop: 2,
  },
});
