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
