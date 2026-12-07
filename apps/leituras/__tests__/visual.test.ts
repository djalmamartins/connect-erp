import { count, greeting } from '../src/lib/format';

/** Textos do visual novo (ADR 0793): número com a palavra certa, sem "(s)", e a saudação do Início. */
describe('count', () => {
  it('usa o singular só para 1', () => {
    expect(count(1, 'leitura', 'leituras')).toBe('1 leitura');
    expect(count(0, 'leitura', 'leituras')).toBe('0 leituras');
    expect(count(11, 'unidade', 'unidades')).toBe('11 unidades');
  });
});

describe('greeting', () => {
  it('muda com a hora do aparelho', () => {
    expect(greeting(new Date(2026, 11, 7, 8, 0))).toBe('Bom dia');
    expect(greeting(new Date(2026, 11, 7, 14, 0))).toBe('Boa tarde');
    expect(greeting(new Date(2026, 11, 7, 21, 0))).toBe('Boa noite');
  });
});
