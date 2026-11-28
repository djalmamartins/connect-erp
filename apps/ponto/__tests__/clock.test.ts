import { ApiError } from '../src/api/client';
import { currentMonth, distance, hm, kinds, meters, shiftMonth, uuid, where, whereText } from '../src/lib/clock';
import { add, afterAttempt, EMPTY, expired, isOffline, pending } from '../src/lib/queue';

const building = { key: 'condo:7', name: 'Residencial Alfa', latitude: -25.4284, longitude: -49.2733, radius_m: 80 };

describe('onde a pessoa está', () => {
  it('dentro do raio com GPS bom', () => {
    const w = where([building], { latitude: -25.4285, longitude: -49.2734, accuracy: 10, mocked: false });
    expect(w.state).toBe('inside');
    expect(whereText(w)).toContain('Residencial Alfa');
  });
  it('longe, local falso, GPS fraco e sem local', () => {
    expect(where([building], { latitude: -25.45, longitude: -49.2733, accuracy: 5, mocked: false }).state).toBe('outside');
    expect(where([building], { latitude: -25.4284, longitude: -49.2733, accuracy: 5, mocked: true }).state).toBe('mocked');
    expect(where([building], { latitude: -25.4284, longitude: -49.2733, accuracy: 250, mocked: false }).state).toBe('weak');
    expect(where([building], { latitude: -25.4284, longitude: -49.2733, accuracy: null, mocked: false }).state).toBe('weak');
    expect(where([], { latitude: -25.4284, longitude: -49.2733, accuracy: 5, mocked: false }).state).toBe('no_place');
    expect(where([building], null).state).toBe('no_gps');
  });
  it('a folga da precisão vai até 30 m, como no servidor', () => {
    expect(where([building], { latitude: -25.4275, longitude: -49.2733, accuracy: 40, mocked: false }).state).toBe('inside');
    expect(where([building], { latitude: -25.427, longitude: -49.2733, accuracy: 90, mocked: false }).state).toBe('outside');
  });
  it('distância e textos', () => {
    expect(Math.round(distance(-25.4284, -49.2733, -25.45, -49.2733))).toBeGreaterThan(2300);
    expect(meters(2401)).toBe('2,4 km');
    expect(meters(80.4)).toBe('80 m');
  });
});

describe('horas e meses', () => {
  it('lê a hora do servidor sem converter fuso', () => {
    expect(hm('2026-11-28T07:58:00-03:00')).toBe('07:58');
  });
  it('alterna entrada e saída', () => {
    const p = (id: number) => ({ id, punched_at: '', method: 'gps' as const, offline: false, nsr: id });
    expect(kinds([p(1), p(2), p(3)])).toEqual(['Entrada', 'Saída', 'Entrada']);
  });
  it('troca de mês e mês de Brasília', () => {
    expect(shiftMonth('2026-01', -1)).toBe('2025-12');
    expect(shiftMonth('2026-12', 1)).toBe('2027-01');
    expect(currentMonth(new Date('2026-12-01T02:00:00Z'))).toBe('2026-11');
  });
  it('uuid no formato que o servidor aceita', () => {
    expect(uuid()).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
  });
});

describe('fila sem internet', () => {
  const input = { latitude: -25.4284, longitude: -49.2733, accuracy: 8, mocked: false, client_id: 'a' };
  it('guarda com a hora do celular e não duplica', () => {
    let s = add(EMPTY, input, new Date('2026-11-28T11:00:00Z'));
    s = add(s, input, new Date('2026-11-28T11:00:05Z'));
    expect(s.items).toHaveLength(1);
    expect(s.items[0].input.offline).toBe(true);
    expect(s.items[0].input.device_time).toBe('2026-11-28T11:00:05.000Z');
  });
  it('enviada sai, sem internet espera, recusada fica com o motivo', () => {
    const s = add(add(EMPTY, input), { ...input, client_id: 'b' });
    expect(afterAttempt(s, 'a', { ok: true }).items.map((i) => i.input.client_id)).toEqual(['b']);
    const waiting = afterAttempt(s, 'a', { ok: false, offline: true, message: 'x' });
    expect(pending(waiting)).toHaveLength(2);
    const refused = afterAttempt(s, 'a', { ok: false, offline: false, message: 'Fora do local' });
    expect(pending(refused).map((i) => i.input.client_id)).toEqual(['b']);
    expect(refused.items[0].error).toBe('Fora do local');
  });
  it('offline é só falta de conexão; 7 dias vencem', () => {
    expect(isOffline(new ApiError(0, 'network', ''))).toBe(true);
    expect(isOffline(new ApiError(422, 'punch_refused', ''))).toBe(false);
    const item = add(EMPTY, input, new Date('2026-11-20T10:00:00Z')).items[0];
    expect(expired(item, new Date('2026-11-28T10:00:01Z'))).toBe(true);
    expect(expired(item, new Date('2026-11-26T10:00:00Z'))).toBe(false);
  });
});
