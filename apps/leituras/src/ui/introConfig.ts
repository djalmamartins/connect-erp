import type { ImageSourcePropType } from 'react-native';

/**
 * O que é deste app na abertura padrão (ADR 0701). O componente IntroSplash.tsx é igual em todos os apps;
 * só este arquivo muda. backgroundColor e markSize precisam bater com o expo-splash-screen do app.json
 * (backgroundColor e imageWidth), para a troca da tela nativa para a animada não pular.
 */
export const INTRO: {
  background: ImageSourcePropType;
  mark: ImageSourcePropType;
  glyph: ImageSourcePropType;
  backgroundColor: string;
  markSize: number;
  glyphSize: number;
  label: string;
  labelColor: string;
  /** Sombra leve no nome, para o branco aparecer em fundo claro. */
  labelShadow: boolean;
  accessibilityLabel: string;
  /** Cor dos ícones da barra de status enquanto a abertura aparece. */
  statusBar: 'light' | 'dark';
} = {
  background: require('../../assets/intro-background.jpg'),
  mark: require('../../assets/intro-mark.png'),
  glyph: require('../../assets/intro-glyph.png'),
  backgroundColor: '#dcf3e5',
  markSize: 64,
  glyphSize: 88,
  label: 'Leituras',
  labelColor: '#0b5e36',
  accessibilityLabel: 'Connect Leituras',
  labelShadow: false,
  statusBar: 'dark',
};
