import React, { useEffect } from 'react';
import { StyleSheet, View } from 'react-native';

interface Props {
  children: React.ReactNode;
}

const STYLE_ID = 'zoi-midnight-sapphire-keyframes';

const AURORA_CSS = `
@keyframes zoiDrift1 {
  0%   { transform: translate3d(-12%, -8%, 0) scale(0.95); opacity: 0.85; }
  50%  { transform: translate3d(26%, 22%, 0) scale(1.20); opacity: 1; }
  100% { transform: translate3d(-4%, 34%, 0) scale(1.04); opacity: 0.88; }
}
@keyframes zoiDrift2 {
  0%   { transform: translate3d(14%, 10%, 0) scale(0.94); opacity: 0.78; }
  50%  { transform: translate3d(-28%, -18%, 0) scale(1.18); opacity: 1; }
  100% { transform: translate3d(-10%, 26%, 0) scale(1.05); opacity: 0.84; }
}
@keyframes zoiDrift3 {
  0%   { transform: translate3d(-10%, 16%, 0) scale(1.08); opacity: 0.72; }
  50%  { transform: translate3d(30%, -26%, 0) scale(0.90); opacity: 0.98; }
  100% { transform: translate3d(12%, -6%, 0) scale(1.12); opacity: 0.80; }
}
@keyframes zoiDrift4 {
  0%   { transform: translate3d(16%, -12%, 0) scale(0.92); opacity: 0.82; }
  50%  { transform: translate3d(-22%, -26%, 0) scale(1.22); opacity: 1; }
  100% { transform: translate3d(6%, 10%, 0) scale(1.02); opacity: 0.86; }
}
.zoi-aurora-orb {
  position: absolute;
  border-radius: 9999px;
  pointer-events: none;
  will-change: transform, opacity;
  filter: blur(42px);
  -webkit-filter: blur(42px);
}
`;

export function AnimatedBlueBackground({ children }: Props) {
  useEffect(() => {
    if (typeof document === 'undefined') return;
    if (document.getElementById(STYLE_ID)) return;
    const styleEl = document.createElement('style');
    styleEl.id = STYLE_ID;
    styleEl.textContent = AURORA_CSS;
    document.head.appendChild(styleEl);
  }, []);

  return (
    <View style={styles.root}>
      {/* Fixed full-screen GPU-composited Midnight Sapphire aurora (iOS Safari 60 FPS) */}
      <div
        aria-hidden="true"
        style={{
          position: 'fixed',
          inset: 0,
          overflow: 'hidden',
          pointerEvents: 'none',
          contain: 'strict',
          zIndex: 0,
          background: 'linear-gradient(180deg, #0A1328 0%, #050914 55%, #060D1E 100%)',
        }}
      >
        {/* Electric Sapphire (1.5x ~4.8s cycle) */}
        <div
          className="zoi-aurora-orb"
          style={{
            width: 390,
            height: 390,
            top: -90,
            left: -80,
            background:
              'radial-gradient(circle, rgba(59,130,246,0.62) 0%, rgba(37,99,235,0.40) 42%, rgba(37,99,235,0) 72%)',
            animation: 'zoiDrift1 5.0s ease-in-out infinite alternate',
          }}
        />
        {/* Soft Baby-Blue (1.5x ~5.8s cycle) */}
        <div
          className="zoi-aurora-orb"
          style={{
            width: 370,
            height: 370,
            top: '24%',
            right: -95,
            background:
              'radial-gradient(circle, rgba(147,197,253,0.46) 0%, rgba(96,165,250,0.30) 44%, rgba(96,165,250,0) 74%)',
            animation: 'zoiDrift2 5.8s ease-in-out infinite alternate',
          }}
        />
        {/* Ice-Cyan Highlight (1.5x ~4.6s cycle) */}
        <div
          className="zoi-aurora-orb"
          style={{
            width: 320,
            height: 320,
            bottom: '16%',
            left: '6%',
            background:
              'radial-gradient(circle, rgba(186,230,253,0.38) 0%, rgba(56,189,248,0.22) 45%, rgba(56,189,248,0) 74%)',
            animation: 'zoiDrift3 4.6s ease-in-out infinite alternate',
          }}
        />
        {/* Deep Royal Indigo (1.5x ~6.8s cycle) */}
        <div
          className="zoi-aurora-orb"
          style={{
            width: 440,
            height: 440,
            bottom: -120,
            right: -85,
            background:
              'radial-gradient(circle, rgba(37,99,235,0.52) 0%, rgba(30,58,138,0.40) 45%, rgba(30,58,138,0) 74%)',
            animation: 'zoiDrift4 6.8s ease-in-out infinite alternate',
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
