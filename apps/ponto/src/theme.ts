/**
 * Tokens do app Connect Ponto (ADR 0697): o ícone escolhido pelo Djalma em 28/11/2026 é a D, digital branca sobre o
 * dourado com o floral Connect. Botões roxos, destaques dourados. Fonte Inter. Os nomes (brand, accent...) são os do
 * kit compartilhado dos apps da equipe.
 */
export const colors = {
  sidebar: '#2a1856',
  sidebarInk: '#f4ead0',
  brand: '#5a3aa6',
  brandStrong: '#38206f',
  brandSoft: '#efe9fa',
  accent: '#b8901f',
  accentSoft: '#faf3dc',
  accentLine: '#ecd27a',
  canvas: '#f8f6fb',
  surface: '#ffffff',
  surfaceMuted: '#f1edf7',
  border: '#e4def0',
  text: '#1f1a29',
  muted: '#655d73',
  faint: '#958ca3',
  success: '#078b4c',
  successSoft: '#e3f4ea',
  warning: '#8a5a10',
  warningSoft: '#fcf1dc',
  danger: '#c0392b',
  dangerSoft: '#fbe8e6',
  info: '#1f7ac4',
  infoSoft: '#e6f1fb',
  onBrand: '#ffffff',
  onDark: '#f4ead0',
  /** Fundo da abertura e do ícone (dourado). */
  gold: '#ecd27a',
  goldStrong: '#b8901f',
} as const;

export const fonts = {
  regular: 'Inter_400Regular',
  medium: 'Inter_500Medium',
  semibold: 'Inter_600SemiBold',
  bold: 'Inter_700Bold',
} as const;

export const space = { 1: 4, 2: 8, 3: 12, 4: 16, 5: 20, 6: 24, 7: 32 } as const;
export const radius = { sm: 8, md: 11, lg: 15, xl: 20, pill: 999 } as const;
export const controlHeight = 44;
