import { whatsappUrl } from '../src/lib/format';
import { dueBadge, highlightParts, pushRecent, shortDuration } from '../src/lib/tickets';

// Regras do visual novo do SAC (ADR 0792).
const now = new Date(2026, 11, 7, 10, 20);

test('tempo curto do atraso', () => {
  expect(shortDuration(0)).toBe('1 min');
  expect(shortDuration(25)).toBe('25 min');
  expect(shortDuration(90)).toBe('1h30');
  expect(shortDuration(182)).toBe('3h');
  expect(shortDuration(60 * 24)).toBe('1 dia');
  expect(shortDuration(60 * 24 * 3 + 10)).toBe('3 dias');
});

test('selo do prazo na linha da fila', () => {
  expect(dueBadge({ due_at: '2026-12-07 08:50:00', status: 'in_progress', late: true }, now)).toEqual({ text: 'Atrasado 1h30', late: true });
  expect(dueBadge({ due_at: '2026-12-07 16:20:00', status: 'open', late: false }, now)).toEqual({ text: 'Vence 16:20', late: false });
  expect(dueBadge({ due_at: '2026-12-08 09:00:00', status: 'open', late: false }, now)).toEqual({ text: 'Vence amanhã 09:00', late: false });
  expect(dueBadge({ due_at: '2026-12-11 09:00:00', status: 'open', late: false }, now)).toEqual({ text: 'Vence 11/12', late: false });
  expect(dueBadge({ due_at: '2026-12-08 09:00:00', status: 'waiting_customer', late: false }, now).text).toBe('Aguardando cliente');
  expect(dueBadge({ due_at: '2026-12-01 09:00:00', status: 'resolved', late: false }, now).text).toBe('Resolvido');
});

test('marca a palavra buscada sem ligar para acento e maiúscula', () => {
  expect(highlightParts('Vazamento na Garagem', 'garagem')).toEqual([{ text: 'Vazamento na ', hit: false }, { text: 'Garagem', hit: true }]);
  expect(highlightParts('Salão de festas', 'salao')).toEqual([{ text: 'Salão', hit: true }, { text: ' de festas', hit: false }]);
  expect(highlightParts('Portão', 'x')).toEqual([{ text: 'Portão', hit: false }]);
  expect(highlightParts('ab ab', 'ab').filter((p) => p.hit)).toHaveLength(2);
});

test('buscas recentes sem repetir e até 6', () => {
  expect(pushRecent(['boleto'], 'Garagem')).toEqual(['Garagem', 'boleto']);
  expect(pushRecent(['garagem', 'boleto'], 'Garagem')).toEqual(['Garagem', 'boleto']);
  expect(pushRecent(['a1', 'a2', 'a3', 'a4', 'a5', 'a6'], 'novo')).toHaveLength(6);
  const list = ['boleto'];
  expect(pushRecent(list, 'x')).toBe(list);
});

test('link do WhatsApp de quem pediu', () => {
  expect(whatsappUrl('(31) 98812-4410')).toBe('https://wa.me/5531988124410');
  expect(whatsappUrl('(31) 3221-0450')).toBe('https://wa.me/553132210450');
  expect(whatsappUrl('+55 31 98812-4410')).toBe('https://wa.me/5531988124410');
  expect(whatsappUrl('123')).toBeNull();
  expect(whatsappUrl(null)).toBeNull();
});
