import { AccessibilityInfo, Animated } from 'react-native';

/**
 * Movimento da barra de abas flutuante (ADR 0721). Arquivo igual em todos os apps de celular.
 *
 * 0 = barra no tamanho normal, 1 = barra pequena. As telas de aba (Screen com `tab`) contam a rolagem
 * com reportTabScroll: empurrar o conteúdo para cima (ver o que está embaixo) encolhe a barra; voltar
 * para cima, chegar ao topo ou tocar num ícone (expandTabBar) faz ela voltar ao normal.
 */
export const tabBarProgress = new Animated.Value(0);

/** Quanto precisa rolar no mesmo sentido para a barra mudar (evita piscar com o dedo parado). */
export const TAB_SCROLL_TRAVEL = 28;
/** Perto do topo a barra fica sempre no tamanho normal. */
export const TAB_SCROLL_TOP = 32;

type ScrollInfo = { y: number; contentHeight?: number; viewportHeight?: number };

let compact = false;
let lastY: number | null = null;
let travel = 0;
let reduceMotion = false;

AccessibilityInfo.isReduceMotionEnabled?.()
  .then((on) => {
    reduceMotion = on;
  })
  .catch(() => undefined);
AccessibilityInfo.addEventListener?.('reduceMotionChanged', (on: boolean) => {
  reduceMotion = on;
});

function animateTo(next: boolean) {
  if (next === compact) return;
  compact = next;
  if (reduceMotion) {
    Animated.timing(tabBarProgress, { toValue: next ? 1 : 0, duration: 120, useNativeDriver: true }).start();
    return;
  }
  Animated.spring(tabBarProgress, {
    toValue: next ? 1 : 0,
    useNativeDriver: true,
    damping: 20,
    stiffness: 210,
    mass: 0.9,
  }).start();
}

/** A barra está pequena agora? */
export function isTabBarCompact(): boolean {
  return compact;
}

/** Volta a barra ao tamanho normal (toque num ícone, troca de aba, tela nova). */
export function expandTabBar(): void {
  lastY = null;
  travel = 0;
  animateTo(false);
}

/** Recebe a posição da rolagem de uma tela de aba e decide se a barra encolhe ou volta. */
export function reportTabScroll({ y, contentHeight, viewportHeight }: ScrollInfo): void {
  // O iPhone deixa a lista passar do fim e voltar (efeito elástico): esse vaivém não conta.
  const max = contentHeight !== undefined && viewportHeight !== undefined ? Math.max(0, contentHeight - viewportHeight) : Infinity;
  const pos = Math.min(Math.max(y, 0), max);
  if (lastY === null) {
    lastY = pos;
    return;
  }
  const dy = pos - lastY;
  lastY = pos;
  if (pos <= TAB_SCROLL_TOP) {
    travel = 0;
    animateTo(false);
    return;
  }
  if (dy === 0) return;
  if (Math.sign(dy) !== Math.sign(travel)) travel = 0;
  travel += dy;
  if (travel >= TAB_SCROLL_TRAVEL) animateTo(true);
  else if (travel <= -TAB_SCROLL_TRAVEL) animateTo(false);
}

/** Só para os testes: volta ao estado inicial. */
export function resetTabBarMotion(): void {
  compact = false;
  lastY = null;
  travel = 0;
  tabBarProgress.setValue(0);
}
