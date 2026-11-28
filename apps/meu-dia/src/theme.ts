/**
 * Tokens do Meu Dia: as cores do ícone do app (ADR 0692 e 0693). Azul do ícone nas ações,
 * azul-escuro nos destaques (progresso do dia, painel da visita, login), dourado Connect só em
 * detalhes, fonte Inter. Verde fica só para "feito" e vermelho para atraso.
 */
export const colors = {
  sidebar: '#123a6e',
  sidebarInk: '#d6e2f2',
  brand: '#1b4d8c',
  brandStrong: '#143d72',
  brandSoft: '#e8f0fa',
  accent: '#c5a131',
  accentSoft: '#fbf4dd',
  canvas: '#eef3f9',
  surface: '#ffffff',
  surfaceMuted: '#f5f8fc',
  border: '#dde5ef',
  text: '#121a31',
  muted: '#5f6b7d',
  faint: '#8792a3',
  success: '#12805c',
  successSoft: '#e3f4ec',
  warning: '#9a6400',
  warningSoft: '#fff8e8',
  danger: '#d92d36',
  dangerSoft: '#fdecee',
  info: '#18587d',
  infoSoft: '#eaf3fc',
  onBrand: '#ffffff',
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
