import { carrierLabel, firstName, formatCode, formatPlate, greeting, isCompleteCode, isStale, kindLabel, PIN_LENGTH, pinPress, timeOf, waitingText } from '../src/lib/portaria';

describe('código de ativação', () => {
  it('põe em maiúsculas, tira o que não vale e coloca o traço no meio', () => {
    expect(formatCode('abcd ef23')).toBe('ABCD-EF23');
    expect(formatCode('abc')).toBe('ABC');
    expect(formatCode('ABCD-EF23-XYZ')).toBe('ABCD-EF23');
  });

  it('não aceita 0, O, 1 e I, que se confundem', () => {
    expect(formatCode('O0I1abcd')).toBe('ABCD');
    expect(isCompleteCode('ABCD-EF23')).toBe(true);
    expect(isCompleteCode('ABCD-EF2')).toBe(false);
    expect(isCompleteCode('ABCD-EF20')).toBe(false);
  });
});

describe('teclado do PIN', () => {
  it('soma dígitos até o limite e apaga o último', () => {
    let pin = '';
    for (const k of ['1', '9', 'x', '7', '3', '5']) pin = pinPress(pin, k);
    expect(pin).toBe('1973');
    expect(pin.length).toBe(PIN_LENGTH);
    expect(pinPress(pin, 'apagar')).toBe('197');
    expect(pinPress('', 'apagar')).toBe('');
  });
});

describe('textos da portaria', () => {
  it('rotula tipo de entrada e transportadora', () => {
    expect(kindLabel('prestador')).toBe('Prestador');
    expect(kindLabel('morador')).toBe('Morador');
    expect(carrierLabel('mercado_livre')).toBe('Mercado Livre');
    expect(carrierLabel('desconhecida')).toBe('Outra');
  });

  it('formata placa antiga e Mercosul', () => {
    expect(formatPlate('abc-1d23')).toBe('ABC1D23');
    expect(formatPlate('abc 1234 9')).toBe('ABC1234');
  });

  it('diz há quanto tempo a encomenda espera e destaca a partir de 5 dias', () => {
    expect(waitingText(0)).toBe('chegou hoje');
    expect(waitingText(1)).toBe('desde ontem');
    expect(waitingText(6)).toBe('há 6 dias');
    expect(isStale(4)).toBe(false);
    expect(isStale(5)).toBe(true);
  });

  it('cumprimenta pela hora e usa o primeiro nome', () => {
    expect(greeting(new Date(2026, 10, 28, 7))).toBe('Bom dia');
    expect(greeting(new Date(2026, 10, 28, 13))).toBe('Boa tarde');
    expect(greeting(new Date(2026, 10, 28, 22))).toBe('Boa noite');
    expect(firstName('  José Carlos Silva ')).toBe('José');
    expect(timeOf('2026-11-28 14:05:00')).toBe('14:05');
    expect(timeOf(null)).toBe('');
  });
});

describe('visual novo (ADR 0795)', () => {
  const { unitShort, unitRest, floorOf, groupByFloor, initials, shiftProgress, duration, timeInside } = require('../src/lib/portaria');

  it('tira o número da unidade para o quadrado', () => {
    expect(unitShort('Apto 402')).toBe('402');
    expect(unitShort('Bloco 2 · Apto 104')).toBe('104');
    expect(unitShort('Casa 3')).toBe('3');
    expect(unitShort('Loja 12A')).toBe('12A');
    expect(unitShort('Portaria')).toBe('POR');
    expect(unitRest('Bloco A · Apto 104')).toBe('Bloco A');
    expect(unitRest('Apto 402')).toBe('');
    expect(unitRest('Torre 2 - Sala 1203')).toBe('Torre 2');
  });

  it('agrupa por andar, do mais alto para o térreo', () => {
    expect(floorOf('Apto 1201')).toEqual({ key: 12, label: '12º andar' });
    expect(floorOf('Casa 3').label).toBe('Outras');
    expect(floorOf('Bloco 2 · Apto 104').label).toBe('1º andar');
    const groups = groupByFloor([{ label: 'Apto 101' }, { label: 'Casa 2' }, { label: 'Apto 402' }, { label: 'Apto 401' }]);
    expect(groups.map((g: { label: string }) => g.label)).toEqual(['4º andar', '1º andar', 'Outras']);
    expect(groups[0].items.map((i: { label: string }) => i.label)).toEqual(['Apto 402', 'Apto 401']);
  });

  it('iniciais e tempo de turno', () => {
    expect(initials('José Raimundo Ferreira')).toBe('JR');
    expect(initials('  rosângela ')).toBe('R');
    expect(duration(100 * 60000)).toBe('1 h 40');
    expect(duration(35 * 60000)).toBe('35 min');
    expect(duration(120 * 60000)).toBe('2 h');
    const p = shiftProgress('2026-12-07T06:00:00-03:00', '2026-12-07T20:00:00-03:00', new Date('2026-12-07T10:20:00-03:00'));
    expect(p.elapsed).toBe('4 h 20');
    expect(Math.round(p.ratio * 100)).toBe(31);
    expect(shiftProgress('x', 'y').ratio).toBe(0);
  });

  it('tempo no prédio desde a entrada', () => {
    const now = new Date(2026, 11, 7, 10, 20);
    expect(timeInside('08:40', now)).toBe('1 h 40');
    expect(timeInside('11:00', now)).toBe('');
  });
});
