import React, { useEffect } from 'react';
import { StyleSheet, View } from 'react-native';

interface Props {
  children: React.ReactNode;
}

const STYLE_ID = 'zoi-patisserie-aurora-keyframes';

const AURORA_CSS = `
@keyframes zoiDrift1 {
  0%   { transform: translate3d(-12%, -8%, 0) scale(0.95); opacity: 0.80; }
  50%  { transform: translate3d(24%, 20%, 0) scale(1.18); opacity: 0.96; }
  100% { transform: translate3d(-4%, 30%, 0) scale(1.04); opacity: 0.84; }
}
@keyframes zoiDrift2 {
  0%   { transform: translate3d(14%, 10%, 0) scale(0.94); opacity: 0.74; }
  50%  { transform: translate3d(-24%, -16%, 0) scale(1.16); opacity: 0.94; }
  100% { transform: translate3d(-8%, 22%, 0) scale(1.04); opacity: 0.80; }
}
@keyframes zoiDrift3 {
  0%   { transform: translate3d(-10%, 14%, 0) scale(1.06); opacity: 0.70; }
  50%  { transform: translate3d(26%, -22%, 0) scale(0.90); opacity: 0.92; }
  100% { transform: translate3d(10%, -6%, 0) scale(1.10); opacity: 0.78; }
}
@keyframes zoiDrift4 {
  0%   { transform: translate3d(14%, -10%, 0) scale(0.94); opacity: 0.80; }
  50%  { transform: translate3d(-20%, -22%, 0) scale(1.18); opacity: 0.98; }
  100% { transform: translate3d(6%, 10%, 0) scale(1.02); opacity: 0.84; }
}
.zoi-bakery-orb {
  position: absolute;
  border-radius: 9999px;
  pointer-events: none;
  will-change: transform, opacity;
  filter: blur(44px);
  -webkit-filter: blur(44px);
}
@media (prefers-reduced-motion: reduce) {
  .zoi-bakery-orb { animation: none !important; }
}
`;

export function AnimatedBlueBackground({ children }: Props) {
  useEffect(() => {
    if (typeof document === 'undefined') return;
    const existing = document.getElementById(STYLE_ID);
    if (existing) {
      existing.textContent = AURORA_CSS;
      return;
    }
    const styleEl = document.createElement('style');
    styleEl.id = STYLE_ID;
    styleEl.textContent = AURORA_CSS;
    document.head.appendChild(styleEl);
  }, []);

  return (
    <View style={styles.root}>
      {/* Fixed full-screen warm Patisserie Espresso & Brioche Amber aurora (iOS Safari 60 FPS) */}
      <div
        aria-hidden="true"
        style={{
          position: 'fixed',
          inset: 0,
          overflow: 'hidden',
          pointerEvents: 'none',
          contain: 'strict',
          zIndex: 0,
          background: 'linear-gradient(180deg, #24140E 0%, #140B08 56%, #1C0F0A 100%)',
        }}
      >
        {/* Brioche Amber */}
        <div
          className="zoi-bakery-orb"
          style={{
            width: 390,
            height: 390,
            top: -90,
            left: -80,
            background:
              'radial-gradient(circle, rgba(249,147,51,0.48) 0%, rgba(234,88,12,0.28) 44%, rgba(234,88,12,0) 74%)',
            animation: 'zoiDrift1 6.0s ease-in-out infinite alternate',
          }}
        />
        {/* Warm Vanilla Cream Glow */}
        <div
          className="zoi-bakery-orb"
          style={{
            width: 360,
            height: 360,
            top: '24%',
            right: -95,
            background:
              'radial-gradient(circle, rgba(247,233,178,0.30) 0%, rgba(217,119,6,0.18) 46%, rgba(217,119,6,0) 74%)',
            animation: 'zoiDrift2 6.8s ease-in-out infinite alternate',
          }}
        />
        {/* Toasted Caramel Highlight */}
        <div
          className="zoi-bakery-orb"
          style={{
            width: 320,
            height: 320,
            bottom: '16%',
            left: '6%',
            background:
              'radial-gradient(circle, rgba(251,146,60,0.32) 0%, rgba(194,65,12,0.20) 46%, rgba(194,65,12,0) 74%)',
            animation: 'zoiDrift3 5.6s ease-in-out infinite alternate',
          }}
        />
        {/* Rich Cocoa Depth */}
        <div
          className="zoi-bakery-orb"
          style={{
            width: 440,
            height: 440,
            bottom: -120,
            right: -85,
            background:
              'radial-gradient(circle, rgba(138,78,44,0.48) 0%, rgba(107,61,36,0.36) 46%, rgba(107,61,36,0) 74%)',
            animation: 'zoiDrift4 7.6s ease-in-out infinite alternate',
          }}
        />
      </div>

      <View style={styles.content}>{children}</View>
    </View>
  );
}

const styles = StyleSheet.create({
  root: {
    flex: 1,
    backgroundColor: 'transparent',
  },
  content: {
    flex: 1,
    zIndex: 1,
    backgroundColor: 'transparent',
  },
});
