import { getCopy, putCopy, savedLabel } from '../src/lib/offlineCopy';
import { dropLocation, EMPTY, normalize, put, putLocation, sendable, afterAttempt, type QueueItem } from '../src/lib/queue';

const item = (meterId: number): QueueItem => ({
  key: `${meterId}:2026-12`,
  input: { meter_id: meterId, competence: '2026-12', reading: '10', read_on: '2026-12-06' },
  photoUri: null,
  condominium: { id: 1, name: 'Vila' },
  kind: 'agua',
  unitLabel: `Apto ${meterId}`,
  meterNumber: `H${meterId}`,
  consumption: 1,
  flagged: false,
  savedAt: '2026-12-06T10:00:00Z',
  attempts: 0,
  error: null,
});

describe('cópia sem internet (ADR 0788)', () => {
  const now = new Date('2026-12-06T12:00:00Z');

  it('guarda por pessoa; outra pessoa conectada começa do zero', () => {
    const a = putCopy(null, 7, 'buildings:2026-12', [{ id: 1 }], now, 5);
    expect(getCopy(a, 7, 'buildings:2026-12')?.data).toEqual([{ id: 1 }]);
    expect(getCopy(a, 8, 'buildings:2026-12')).toBeNull();
    const b = putCopy(a, 8, 'route:1:2026-12', { meters: [] }, now, 5);
    expect(Object.keys(b.entries)).toEqual(['route:1:2026-12']);
  });

  it('mantém só as mais recentes', () => {
    let c = null;
    for (let i = 0; i < 4; i++) c = putCopy(c, 7, `route:${i}:2026-12`, i, new Date(now.getTime() + i * 1000), 3);
    expect(Object.keys(c!.entries).sort()).toEqual(['route:1:2026-12', 'route:2:2026-12', 'route:3:2026-12']);
  });

  it('diz de quando é a cópia', () => {
    const local = new Date(2026, 11, 6, 14, 32);
    expect(savedLabel(local.toISOString(), new Date(2026, 11, 6, 18, 0))).toBe('de hoje às 14:32');
    expect(savedLabel(local.toISOString(), new Date(2026, 11, 7, 9, 0))).toBe('de ontem às 14:32');
  });
});

describe('fila com o "Estou aqui" (ADR 0788)', () => {
  it('arquivo antigo sem posições continua valendo', () => {
    expect(normalize({ userId: 3, items: [], skips: [] })).toEqual({ userId: 3, items: [], skips: [], locations: [] });
    expect(normalize(null)).toEqual(EMPTY);
    expect(normalize({ items: 'x' })).toEqual(EMPTY);
  });

  it('uma posição por prédio, a mais nova vale', () => {
    let s = putLocation(EMPTY, { condominiumId: 1, latitude: 1, longitude: 1, at: 'a' });
    s = putLocation(s, { condominiumId: 1, latitude: 2, longitude: 2, at: 'b' });
    s = putLocation(s, { condominiumId: 2, latitude: 3, longitude: 3, at: 'c' });
    expect(s.locations.map((l) => l.latitude)).toEqual([2, 3]);
    expect(dropLocation(s, 1).locations.map((l) => l.condominiumId)).toEqual([2]);
  });

  it('conta o que ainda vai sozinho: leitura recusada pelo ERP não conta', () => {
    let s = put(put(EMPTY, item(1)), item(2));
    s = putLocation(s, { condominiumId: 1, latitude: 1, longitude: 1, at: 'a' });
    expect(sendable(s)).toBe(3);
    s = afterAttempt(s, '2:2026-12', { ok: false, offline: false, message: 'Mês fechado' });
    expect(sendable(s)).toBe(2);
  });
});
