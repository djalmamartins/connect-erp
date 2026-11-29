import { expandTabBar, isTabBarCompact, reportTabScroll, resetTabBarMotion } from '../src/ui/tabBarMotion';

/** Rola a tela de aba até cada posição, como o onScroll do Screen faz. */
function scrollTo(...ys: number[]) {
  for (const y of ys) reportTabScroll({ y, contentHeight: 3000, viewportHeight: 800 });
}

describe('barra de abas que encolhe ao rolar (ADR 0722)', () => {
  beforeEach(() => resetTabBarMotion());

  it('encolhe ao empurrar o conteúdo para cima e volta ao rolar de volta', () => {
    scrollTo(0, 40, 80, 120);
    expect(isTabBarCompact()).toBe(true);
    scrollTo(110, 100, 80);
    expect(isTabBarCompact()).toBe(false);
  });

  it('não muda com movimento pequeno do dedo', () => {
    scrollTo(200, 210, 205, 215);
    expect(isTabBarCompact()).toBe(false);
  });

  it('fica normal perto do topo', () => {
    scrollTo(0, 200, 300);
    expect(isTabBarCompact()).toBe(true);
    scrollTo(10);
    expect(isTabBarCompact()).toBe(false);
  });

  it('volta ao tocar num ícone e não conta o vaivém elástico do fim da lista', () => {
    scrollTo(0, 300, 600);
    expect(isTabBarCompact()).toBe(true);
    scrollTo(2300, 2260, 2200); // passou do fim (máximo 2200) e voltou: não é rolar para cima
    expect(isTabBarCompact()).toBe(true);
    expandTabBar();
    expect(isTabBarCompact()).toBe(false);
    scrollTo(1400); // primeira posição depois do toque só marca o ponto de partida
    expect(isTabBarCompact()).toBe(false);
  });
});
