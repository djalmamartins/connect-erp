/**
 * Quadros da animação do aviso de sucesso do ERP (ADR 0120): a logo da Connect se apaga pela haste,
 * o que sobra vira uma bolinha e a bolinha desenha o check. São 60 quadros a 30 por segundo,
 * numa folha de 10 colunas por 6 linhas (assets/intro-check-frames.png, 260 px por quadro),
 * gerados a partir do mesmo SVG do erp.js.
 */
export const FRAME_SHEET = { cols: 10, rows: 6, fps: 30 } as const;
export const FRAME_COUNT = FRAME_SHEET.cols * FRAME_SHEET.rows;
/** Lado de um quadro na tela (pt). */
export const FRAME_SIZE = 130;

/**
 * Pares (entrada, saída) que fazem a folha pular de quadro em quadro, sem deslizar entre eles.
 * `axis` 'x' devolve o deslocamento da coluna e 'y' o da linha.
 */
export function frameSteps(axis: 'x' | 'y'): { inputRange: number[]; outputRange: number[] } {
  const inputRange: number[] = [];
  const outputRange: number[] = [];
  for (let i = 0; i < FRAME_COUNT; i++) {
    const cell = axis === 'x' ? i % FRAME_SHEET.cols : Math.floor(i / FRAME_SHEET.cols);
    inputRange.push(i, i + 0.999);
    outputRange.push(-cell * FRAME_SIZE, -cell * FRAME_SIZE);
  }
  return { inputRange, outputRange };
}
