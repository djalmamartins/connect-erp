import type { MonthDay, PunchBrief, Receipt } from '../src/api/ponto';
import type { Waiting } from '../src/lib/queue';
import { adjustDays, adjustKind, dayParts, duration, groupByDay, lastDayOf, matchReceipt, monthBars, receiptKinds, receiptText, shortDay, timeline, workedToday } from '../src/lib/visual';

// Regras do visual novo do Ponto (ADR 0798).
const P = (id: number, at: string, extra: Partial<PunchBrief> = {}): PunchBrief => ({ id, punched_at: `2026-12-07T${at}:00-03:00`, method: 'gps', offline: false, nsr: 1190 + id, ...extra });
const R = (id: number, day: string, at: string, extra: Partial<Receipt> = {}): Receipt => ({
  id,
  nsr: 1190 + id,
  punched_at: `2026-12-${day}T${at}:00-03:00`,
  method: 'gps',
  offline: false,
  place: 'Edifício Serra do Curral',
  distance_m: 18,
  employer: { name: 'Condomínio Edifício Serra do Curral', document: '12.345.678/0001-90', address: 'Rua Professor Estevão Pinto, 1200, Serra, BH/MG' },
  worker: { name: 'Antônio Carlos Ribeiro', document_masked: '***.482.316-**' },
  hash: 'x',
  code: '7F3A 91C2 4E8B 0D65',
  ...extra,
});

test('tempo trabalhado', () => {
  expect(duration(0)).toBe('0 min');
  expect(duration(45)).toBe('45 min');
  expect(duration(243)).toBe('4h03');
  expect(duration(480)).toBe('8h00');
  expect(workedToday(['T07:58'], 12 * 60 + 1)).toBe(243);
  expect(workedToday(['T07:58', 'T12:01'], 13 * 60)).toBe(243);
  expect(workedToday(['T07:58', 'T12:01', 'T13:00'], 14 * 60)).toBe(303);
  expect(workedToday([], 600)).toBe(0);
});

test('linha do tempo de hoje com a guardada sem internet e a próxima', () => {
  const waiting: Waiting[] = [{ input: { latitude: 1, longitude: 1, accuracy: 5, mocked: false, client_id: 'a', offline: true, device_time: new Date(2026, 11, 7, 12, 1).toISOString() }, savedAt: new Date(2026, 11, 7, 12, 1).toISOString(), attempts: 0, error: null }];
  const items = timeline([P(8, '07:58')], waiting);
  expect(items.map((i) => [i.kind, i.time, i.state])).toEqual([
    ['Entrada', '07:58', 'done'],
    ['Saída', '12:01', 'waiting'],
    ['Entrada', '—', 'next'],
  ]);
  expect(items[0]!.sub).toBe('NSR 1198 · GPS');
  const refused: Waiting[] = [{ ...waiting[0]!, error: 'Fora do local de trabalho.' }];
  expect(timeline([P(8, '07:58')], refused).map((i) => [i.kind, i.state])).toEqual([
    ['Entrada', 'done'],
    ['Saída', 'refused'],
    ['Saída', 'next'],
  ]);
  expect(timeline([], []).map((i) => i.kind)).toEqual(['Entrada']);
});

test('dias e barrinhas do mês', () => {
  expect(shortDay('2026-12-07')).toBe('seg 07/12');
  expect(dayParts('2026-12-05')).toEqual({ day: '05', week: 'sáb' });
  const days: MonthDay[] = [
    { date: '2026-12-01', minutes: 489, hours: '8h09', incomplete: false, punches: [] },
    { date: '2026-12-04', minutes: 244, hours: '—', incomplete: true, punches: [] },
  ];
  const bars = monthBars(days, '2026-12', 5);
  expect(bars).toHaveLength(5);
  expect(bars[0]).toEqual({ day: 1, ratio: 1, incomplete: false });
  expect(bars[1]!.ratio).toBe(0);
  expect(bars[3]!.incomplete).toBe(true);
  expect(lastDayOf('2026-12', '2026-12', 7)).toBe(7);
  expect(lastDayOf('2026-11', '2026-12', 7)).toBe(30);
  expect(lastDayOf('2026-02', '2026-12', 7)).toBe(28);
});

test('comprovantes por dia, Entrada e Saída, busca e texto para compartilhar', () => {
  const list = [R(9, '07', '12:01'), R(8, '07', '07:58'), R(7, '05', '12:00')];
  const groups = groupByDay(list);
  expect(groups.map((g) => [g.date, g.items.length])).toEqual([
    ['2026-12-07', 2],
    ['2026-12-05', 1],
  ]);
  const k = receiptKinds(groups[0]!.items);
  expect(k.get(8)).toBe('Entrada');
  expect(k.get(9)).toBe('Saída');
  expect(matchReceipt(list[0]!, '07/12')).toBe(true);
  expect(matchReceipt(list[0]!, '1199')).toBe(true);
  expect(matchReceipt(list[2]!, '07/12')).toBe(false);
  expect(matchReceipt(list[0]!, 'serra')).toBe(true);
  expect(matchReceipt(list[0]!, '')).toBe(true);
  const text = receiptText(list[0]!, 'Saída');
  // Os campos da Portaria 671 que o comprovante mostra vão também no texto.
  for (const part of ['07/12/2026 às 12:01', 'NSR 1199', 'CPF ***.482.316-**', '12.345.678/0001-90', 'Rua Professor Estevão Pinto', '7F3A 91C2 4E8B 0D65', 'Saída']) {
    expect(text).toContain(part);
  }
});

test('pedido de ajuste: últimos dias e como a hora entra', () => {
  const days: MonthDay[] = [{ date: '2026-12-04', minutes: 244, hours: '—', incomplete: true, punches: [P(1, '07:57'), P(2, '12:01'), P(3, '13:02')] }];
  const list = adjustDays(days, '2026-12-07', 4);
  expect(list.map((d) => d.date)).toEqual(['2026-12-07', '2026-12-06', '2026-12-05', '2026-12-04']);
  expect(list[3]!.incomplete).toBe(true);
  expect(adjustDays([], '2026-12-02', 3).map((d) => d.date)).toEqual(['2026-12-02', '2026-12-01', '2026-11-30']);
  const punches = days[0]!.punches;
  expect(adjustKind(punches, '17:05')).toBe('Saída');
  expect(adjustKind(punches, '07:00')).toBe('Entrada');
  expect(adjustKind(punches, '12:30')).toBe('Entrada');
  expect(adjustKind([], '08:00')).toBe('Entrada');
});
