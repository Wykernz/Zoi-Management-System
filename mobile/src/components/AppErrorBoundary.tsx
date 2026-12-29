import React from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { glassCard, theme } from '@/theme';

interface State {
  hasError: boolean;
  errorMessage: string | null;
}

export class AppErrorBoundary extends React.Component<
  { children: React.ReactNode },
  State
> {
  state: State = { hasError: false, errorMessage: null };

  static getDerivedStateFromError(error: Error): State {
    return {
      hasError: true,
      errorMessage: error?.message || 'An unexpected error occurred.',
    };
  }

  componentDidCatch(error: Error) {
    if (__DEV__) {
      // eslint-disable-next-line no-console
      console.error('[AppErrorBoundary]', error);
    }
  }

  handleReset = () => {
    this.setState({ hasError: false, errorMessage: null });
  };

  render() {
    if (this.state.hasError) {
      return (
        <View style={styles.wrap}>
          <View style={styles.card}>
            <Ionicons name="alert-circle-outline" size={38} color={theme.warning} />
            <Text style={styles.title}>Something went wrong</Text>
            <Text style={styles.subtitle}>
              Your local data is safe. Tap below to reload this screen.
            </Text>
            {this.state.errorMessage ? (
              <Text style={styles.detail} numberOfLines={3}>
                {this.state.errorMessage}
              </Text>
            ) : null}
            <Pressable
              onPress={this.handleReset}
              style={styles.btn}
              accessibilityRole="button"
              accessibilityLabel="Reload screen"
            >
              <Text style={styles.btnText}>Reload Screen</Text>
            </Pressable>
          </View>
        </View>
      );
    }

    return this.props.children;
  }
}

const styles = StyleSheet.create({
  wrap: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    padding: 24,
    backgroundColor: 'transparent',
  },
  card: {
    ...glassCard,
    width: '100%',
    maxWidth: 380,
    padding: 24,
    alignItems: 'center',
    gap: 10,
  },
  title: {
    fontSize: 18,
    fontWeight: '700',
    color: theme.ink,
  },
  subtitle: {
    fontSize: 13,
    color: theme.muted,
    textAlign: 'center',
    lineHeight: 19,
  },
  detail: {
    fontSize: 11,
    color: theme.warning,
    textAlign: 'center',
    marginTop: 2,
  },
  btn: {
    marginTop: 8,
    backgroundColor: theme.primary,
    paddingHorizontal: 22,
    paddingVertical: 12,
    borderRadius: 999,
    minHeight: 44,
    justifyContent: 'center',
  },
  btnText: {
    color: '#FFFFFF',
    fontSize: 14,
    fontWeight: '700',
  },
});
