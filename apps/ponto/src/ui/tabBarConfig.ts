import type Ionicons from '@expo/vector-icons/Ionicons';
import type { ComponentProps } from 'react';
import { colors } from '../theme';

type IconName = ComponentProps<typeof Ionicons>['name'];

/**
 * O que é deste app na barra de abas flutuante (ADR 0721), no roxo do Ponto. O componente FloatingTabBar.tsx e o
 * movimento tabBarMotion.ts são iguais em todos os apps; só este arquivo muda.
 */
export const TAB_BAR: {
  /** Ícone de cada aba (nome da rota): contorno quando parada, cheio quando aberta. */
  icons: Record<string, [IconName, IconName]>;
  activeColor: string;
  inactiveColor: string;
  /** Fundo arredondado da aba aberta. */
  activeBg: string;
  shadowColor: string;
  /** Vidro no iPhone (com desfoque) e no Android (sem desfoque forte, branco mais denso). */
  glass: string;
  glassAndroid: string;
} = {
  icons: {
  index: ['finger-print-outline', 'finger-print'],
  mes: ['calendar-outline', 'calendar'],
  comprovantes: ['document-text-outline', 'document-text'],
  conta: ['person-circle-outline', 'person-circle'],
  },
  activeColor: colors.brand,
  inactiveColor: colors.muted,
  activeBg: 'rgba(90,58,166,0.13)',
  shadowColor: '#38206f',
  glass: 'rgba(255,255,255,0.55)',
  glassAndroid: 'rgba(255,255,255,0.88)',
};
