/**
 * Tokens do app Leituras (ADR 0695): o verde-clarinho do ícone aprovado (hidrômetro, 28/11/2026) no fundo e o verde
 * da Connect nos botões. Fonte Inter. Os nomes (brand, accent...) são os do kit compartilhado dos apps da equipe.
 */
export const colors = {
  sidebar: '#0d2e27',
  sidebarInk: '#dcf3e5',
  brand: '#078b4c',
  brandStrong: '#056b3a',
  brandSoft: '#e3f4ea',
  accent: '#078b4c',
  accentSoft: '#e3f4ea',
  accentLine: '#b9e4ca',
  canvas: '#f3f8f5',
  surface: '#ffffff',
  surfaceMuted: '#eef3f0',
  border: '#dfe8e3',
  text: '#0d2e27',
  muted: '#5d6b65',
  faint: '#8a9a93',
  success: '#078b4c',
  successSoft: '#e3f4ea',
  warning: '#8a5a10',
  warningSoft: '#fcf1dc',
  danger: '#c0392b',
  dangerSoft: '#fbe8e6',
  info: '#1f7ac4',
  infoSoft: '#e6f1fb',
  onBrand: '#ffffff',
  onDark: '#dcf3e5',
  /** Fundo da abertura e do ícone. */
  mint: '#dcf3e5',
  mintStrong: '#b9e4ca',
} as const;

/** Cor de cada tipo de relógio (água azul, gás laranja, energia dourada), como nas prévias aprovadas. */
export const kindTone: Record<string, { fg: string; bg: string; icon: 'water' | 'flame' | 'flash' | 'speedometer' }> = {
  agua: { fg: '#1f7ac4', bg: '#e6f1fb', icon: 'water' },
  gas: { fg: '#d9822b', bg: '#fbefe3', icon: 'flame' },
  energia: { fg: '#b08d1e', bg: '#f8f2dc', icon: 'flash' },
};

export const fonts = {
  regular: 'Inter_400Regular',
  medium: 'Inter_500Medium',
  semibold: 'Inter_600SemiBold',
  bold: 'Inter_700Bold',
} as const;

export const space = { 1: 4, 2: 8, 3: 12, 4: 16, 5: 20, 6: 24, 7: 32 } as const;
export const radius = { sm: 8, md: 11, lg: 15, xl: 20, pill: 999 } as const;
export const controlHeight = 44;
