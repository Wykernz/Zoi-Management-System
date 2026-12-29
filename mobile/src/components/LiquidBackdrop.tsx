import React from 'react';
import { AnimatedBlueBackground } from './AnimatedBlueBackground';

interface Props {
  children: React.ReactNode;
  variant?: 'tab' | 'hero';
}

export function LiquidBackdrop({ children }: Props) {
  return <AnimatedBlueBackground>{children}</AnimatedBlueBackground>;
}
