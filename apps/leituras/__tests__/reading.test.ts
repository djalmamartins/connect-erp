import type { Meter } from '../src/api/leituras';
import {
  candidates,
  checkConsumption,
  competenceLabel,
  consumption,
  digitRuns,
  distanceLabel,
  formatReading,
  guessReading,
  issueTag,
  nextMeter,
  parseReading,
  toInput,
  type MeterState,
} from '../src/lib/reading';

describe('número da leitura', () => {
  it('aceita vírgula ou ponto, até 9 inteiros e 3 decimais, como o ERP', () => {
    expect(parseReading('1234,567')).toBe(1234.567);
    expect(parseReading(' 1234.5 ')).toBe(1234.5);
    expect(parseReading('12')).toBe(12);
    expect(parseReading('1234,5678')).toBeNull();
    expect(parseReading('1.234,5')).toBeNull();
    expect(parseReading('')).toBeNull();
    expect(parseReading('-3')).toBeNull();
    expect(parseReading('1234567890')).toBeNull();
  });

  it('formata em pt-BR sem zeros sobrando', () => {
    expect(formatReading(1234.5)).toBe('1.234,5');
    expect(formatReading(1234)).toBe('1.234');
    expect(formatReading(0.125)).toBe('0,125');
    expect(formatReading(null)).toBe('—');
    expect(toInput(1234.5)).toBe('1234,5');
    expect(toInput(12)).toBe('12');
    expect(consumption(1222.1, 1234.5)).toBe(12.4);
  });
});

describe('conferência no celular (mesmas regras do ERP)', () => {
  it('consumo normal, zero, acima e abaixo da média', () => {
    expect(checkConsumption(12, 11.8)).toEqual({ kind: 'ok', average: 11.8 });
    expect(checkConsumption(0, 11.8).kind).toBe('zero');
    expect(checkConsumption(40.6, 13)).toMatchObject({ kind: 'spike', ratio: 3.12 });
    expect(checkConsumption(4, 11.8).kind).toBe('drop');
    expect(checkConsumption(-1, 10).kind).toBe('negative');
    expect(checkConsumption(500, null).kind).toBe('ok');
  });

  it('etiqueta curta para a lista do prédio', () => {
    expect(issueTag('spike', 40.6, 13.5)).toBe('3× a média');
    expect(issueTag('zero', 0, 10)).toBe('consumo zero');
  });
});

describe('números lidos na foto', () => {
  it('junta algarismos separados e troca letras parecidas só perto de algarismos', () => {
    expect(digitRuns(['0 1 2 3 4 5'])).toEqual(['012345']);
    expect(digitRuns(['O1234'])).toEqual(['01234']);
    expect(digitRuns(['m³ Classe B', '01234,5'])).toEqual(['01234,5']);
    expect(digitRuns(['12'])).toEqual([]);
  });

  it('gera as leituras possíveis com 0 a 3 casas', () => {
    expect(candidates('012345').map((c) => c.value)).toEqual([12345, 1234.5, 123.45, 12.345]);
    expect(candidates('1234,5')).toEqual([{ value: 1234.5, decimals: 1 }]);
  });

  it('escolhe a leitura que continua a anterior e fica perto da média', () => {
    // Visor 01234 + 5 vermelho; anterior 1.222,1 e média 11,8: 1.234,5 (12,4 de consumo).
    expect(guessReading(['0 1 2 3 4 5', 'Nº 12A345678'], 1222.1, 11.8).value).toBe(1234.5);
    // Sem média: o menor consumo que não volta para trás.
    expect(guessReading(['012345'], 1222.1, null).value).toBe(1234.5);
    // Número de série sozinho não serve.
    expect(guessReading(['345678'], 1222.1, 11.8).value).toBeNull();
    expect(guessReading([], 10, null)).toEqual({ value: null, runs: [] });
  });
});

describe('próximo relógio', () => {
  const meter = (id: number, kind: Meter['kind']): Meter => ({
    meter_id: id, kind, unit: 'm³', number: `H${id}`, where: null, unit_id: id, unit_label: `Apto ${id}`, previous_reading: 0, previous_read_on: null, average: null, reading: null, issues: [],
  });
  const meters = [meter(1, 'agua'), meter(2, 'agua'), meter(3, 'agua'), meter(4, 'gas')];

  it('segue no mesmo tipo, volta para os que ficaram para trás e passa ao outro tipo', () => {
    const state = (done: number[]) => (m: Meter): MeterState => (done.includes(m.meter_id) ? 'done' : 'todo');
    expect(nextMeter(meters, state([]), null)?.meter_id).toBe(1);
    expect(nextMeter(meters, state([1]), 1)?.meter_id).toBe(2);
    expect(nextMeter(meters, state([2, 3]), 3)?.meter_id).toBe(1);
    expect(nextMeter(meters, state([1, 2, 3]), 3)?.meter_id).toBe(4);
    expect(nextMeter(meters, state([1, 2, 3, 4]), 4)).toBeNull();
  });
});

describe('textos', () => {
  it('distância e mês', () => {
    expect(distanceLabel(40)).toBe('40 m daqui');
    expect(distanceLabel(1240)).toBe('1,2 km daqui');
    expect(distanceLabel(null)).toBe('');
    expect(competenceLabel('2026-11')).toBe('Novembro de 2026');
  });
});
