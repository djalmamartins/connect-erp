import { FRAME_COUNT, FRAME_SIZE, frameSteps } from '../src/lib/introFrames';

describe('abertura do Meu Dia (folha de quadros)', () => {
  it('tem 60 quadros e a entrada sempre crescente', () => {
    const { inputRange } = frameSteps('x');
    expect(FRAME_COUNT).toBe(60);
    expect(inputRange).toHaveLength(120);
    for (let i = 1; i < inputRange.length; i++) expect(inputRange[i]).toBeGreaterThan(inputRange[i - 1]);
  });

  it('o primeiro quadro é a logo parada e o último é o check (coluna 9, linha 5)', () => {
    const x = frameSteps('x').outputRange;
    const y = frameSteps('y').outputRange;
    expect(x[0]).toBeCloseTo(0);
    expect(y[0]).toBeCloseTo(0);
    expect(x[x.length - 1]).toBe(-9 * FRAME_SIZE);
    expect(y[y.length - 1]).toBe(-5 * FRAME_SIZE);
  });

  it('pula de quadro em quadro, sem valor no meio', () => {
    const { outputRange } = frameSteps('x');
    expect(outputRange[2]).toBe(-FRAME_SIZE);
    expect(outputRange[3]).toBe(-FRAME_SIZE);
  });
});
