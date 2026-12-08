/**
 * Tokens do app Portaria (ADR 0696): o vinho do ícone aprovado (escudo, opção A, 28/11/2026) nos botões e o dourado da
 * Connect nos detalhes. Fonte Inter. Os nomes (brand, accent...) são os do kit compartilhado dos apps da equipe.
 */
export const colors = {
  sidebar: '#22191c',
  /** Vinho escuro dos topos (Início, Turno), da entrada (Ativar, Quem está no turno, PIN) e da coluna do tablet. ADR 0795. */
  dark: '#4a1124',
  darkLine: 'rgba(255,255,255,0.14)',
  darkSoft: 'rgba(255,255,255,0.09)',
  darkMuted: 'rgba(255,255,255,0.68)',
  sidebarInk: '#f6e9ed',
  brand: '#7a1d36',
  brandStrong: '#5c1326',
  brandSoft: '#f6e9ed',
  accent: '#7a1d36',
  accentSoft: '#f6e9ed',
  accentLine: '#e5c6cf',
  gold: '#c5a131',
  goldSoft: '#f8f2dc',
  /** Dourado claro do nome na abertura; pontos do PIN e links sobre o vinho escuro. */
  goldLight: '#f1d77d',
  /** Avatar do porteiro: dourado mais fechado, para o branco das iniciais ler bem. */
  goldDeep: '#a9852a',
  canvas: '#faf6f7',
  surface: '#ffffff',
  surfaceMuted: '#f3eef0',
  border: '#eadde1',
  text: '#22191c',
  muted: '#6d5f64',
  faint: '#9a8b90',
  success: '#078b4c',
  successSoft: '#e3f4ea',
  warning: '#8a5a10',
  warningSoft: '#fcf1dc',
  danger: '#c0392b',
  dangerSoft: '#fbe8e6',
  info: '#1f7ac4',
  infoSoft: '#e6f1fb',
  onBrand: '#ffffff',
  onDark: '#f6e9ed',
} as const;

export const fonts = {
  regular: 'Inter_400Regular',
  medium: 'Inter_500Medium',
  semibold: 'Inter_600SemiBold',
  bold: 'Inter_700Bold',
} as const;

export const space = { 1: 4, 2: 8, 3: 12, 4: 16, 5: 20, 6: 24, 7: 32 } as const;
export const radius = { sm: 8, md: 11, lg: 15, xl: 20, pill: 999 } as const;
/** Botões maiores que nos outros apps: o tablet fica no balcão e é tocado de pé, às vezes com luva. */
export const controlHeight = 50;
/** A partir desta largura (tablet deitado ou em pé) as telas usam duas colunas. */
export const TABLET_WIDTH = 760;
