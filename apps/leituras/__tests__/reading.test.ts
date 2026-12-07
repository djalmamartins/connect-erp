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
  maskReading,
  byUnit,
  groupByUnit,
  matchUnit,
  shortUnit,
  unitDone,
  unitSiblings,
  parseReading,
  toInput,
  toMaskedInput,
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

describe('unidades do prédio (ADR 0788)', () => {
  const meter = (id: number, kind: Meter['kind'], unit: number | null, label: string): Meter => ({
    meter_id: id, kind, unit: 'm³', number: `H${id}`, where: null, unit_id: unit, unit_label: label, previous_reading: 0, previous_read_on: null, average: null, reading: null, issues: [],
  });
  // Como o ERP manda: todos os de água e depois todos os de gás.
  const meters = [
    meter(1, 'agua', 101, '101'), meter(2, 'agua', 102, '102'), meter(3, 'agua', 1001, '1001'), meter(4, 'agua', 201, '201'),
    meter(5, 'gas', 101, '101'), meter(6, 'gas', 102, '102'), meter(7, 'gas', 201, '201'), meter(8, 'agua', null, ''),
  ];

  it('ordem natural por unidade, água antes do gás, área comum no fim', () => {
    expect(byUnit(meters).map((m) => m.meter_id)).toEqual([1, 5, 2, 6, 4, 7, 3, 8]);
    expect(unitSiblings(meters, meters[0]).map((m) => m.kind)).toEqual(['agua', 'gas']);
  });

  it('agrupa por unidade, do térreo para cima ou do alto para baixo', () => {
    const up = groupByUnit(meters, 'up');
    expect(up.map((g) => g.label)).toEqual(['101', '102', '201', '1001', 'Área comum · H8']);
    expect(up[0].meters.map((m) => m.kind)).toEqual(['agua', 'gas']);
    expect(groupByUnit(meters, 'down').map((g) => g.label)).toEqual(['1001', '201', '102', '101', 'Área comum · H8']);
  });

  it('duplex: gás e água da mesma unidade ficam juntos para escolher qualquer um', () => {
    const duplex = [meter(1, 'gas', 7, 'Cobertura 1'), meter(2, 'agua', 7, 'Cobertura 1')];
    expect(groupByUnit(duplex)[0].meters.map((m) => m.kind)).toEqual(['agua', 'gas']);
  });

  it('nome curto no quadrado: número grande e bloco pequeno', () => {
    expect(shortUnit('A - 101')).toEqual({ main: '101', sub: 'A' });
    expect(shortUnit('Bloco A · Apto 103')).toEqual({ main: '103', sub: 'Bloco A' });
    expect(shortUnit('Casa 3')).toEqual({ main: 'Casa 3', sub: '' });
  });

  it('unidade lida quando todos os relógios do recorte estão no ERP ou esperando envio', () => {
    const [g101] = groupByUnit(meters);
    const st = (map: Record<number, MeterState>) => (m: Meter): MeterState => map[m.meter_id] ?? 'todo';
    expect(unitDone(g101, st({ 1: 'done' }))).toBe(false);
    expect(unitDone(g101, st({ 1: 'done', 5: 'pending' }))).toBe(true);
    expect(unitDone(g101, st({ 1: 'done', 5: 'skipped' }))).toBe(false);
  });

  it('busca pelo número da unidade', () => {
    const [g101, , , g1001] = groupByUnit(meters);
    expect(matchUnit(g1001, '1001')).toBe(true);
    expect(matchUnit(g101, '1001')).toBe(false);
    expect(matchUnit(g101, ' ')).toBe(true);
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

describe('vírgula automática ao digitar (ADR 0784)', () => {
  it('água e gás: a vírgula entra sozinha antes dos 3 últimos dígitos', () => {
    expect(maskReading('1', 3)).toBe('0,001');
    expect(maskReading('0,0012', 3)).toBe('0,012');
    expect(maskReading('1234567', 3)).toBe('1234,567');
    expect(maskReading('00012345', 3)).toBe('12,345');
    expect(parseReading(maskReading('00012345', 3))).toBe(12.345);
  });

  it('apagar volta os dígitos e apagar tudo deixa vazio', () => {
    expect(maskReading('1234,56', 3)).toBe('123,456');
    expect(maskReading('0,00', 3)).toBe('');
    expect(maskReading('', 3)).toBe('');
  });

  it('no máximo 9 inteiros e 3 decimais', () => {
    expect(maskReading('1234567890123', 3)).toBe('123456789,012');
  });

  it('energia: sem vírgula automática, aceita uma vírgula digitada', () => {
    expect(maskReading('12345', 0)).toBe('12345');
    expect(maskReading('123.4.5', 0)).toBe('123,45');
  });

  it('número salvo ou lido na foto já entra na máscara', () => {
    expect(toMaskedInput(1234.5, 3)).toBe('1234,500');
    expect(toMaskedInput(0.5, 3)).toBe('0,500');
    expect(toMaskedInput(0, 3)).toBe('0,000');
    expect(toMaskedInput(1234.5, 0)).toBe('1234,5');
    expect(toMaskedInput(null, 3)).toBe('');
  });
});
