import { ApiError } from '../src/api/client';
import { readingFields } from '../src/api/leituras';
import { frameOnPhoto, squareAround } from '../src/lib/ocr';
import { afterAttempt, dropOldSkips, EMPTY, isOffline, put, skip, type QueueItem } from '../src/lib/queue';

const item = (meterId: number, reading = '10'): QueueItem => ({
  key: `${meterId}:2026-11`,
  input: { meter_id: meterId, competence: '2026-11', reading, read_on: '2026-11-28' },
  photoUri: null,
  condominium: { id: 1, name: 'Vila' },
  kind: 'agua',
  unitLabel: `Apto ${meterId}`,
  meterNumber: `H${meterId}`,
  consumption: 1,
  flagged: false,
  savedAt: '2026-11-28T10:00:00Z',
  attempts: 0,
  error: null,
});

describe('fila do celular', () => {
  it('a mesma leitura troca a anterior e tira o "pulado"', () => {
    let state = skip(EMPTY, { key: '1:2026-11', condominiumId: 1, reason: 'Sem acesso', at: '' });
    state = put(state, item(1, '10'));
    state = put(state, item(1, '11'));
    expect(state.items.map((i) => i.input.reading)).toEqual(['11']);
    expect(state.skips).toEqual([]);
  });

  it('sem internet espera; recusa do ERP fica marcada; enviada sai da fila', () => {
    let state = put(put(EMPTY, item(1)), item(2));
    state = afterAttempt(state, '1:2026-11', { ok: false, offline: true, message: 'Sem conexão' });
    expect(state.items[0]).toMatchObject({ attempts: 1, error: null });
    state = afterAttempt(state, '2:2026-11', { ok: false, offline: false, message: 'Mês fechado' });
    expect(state.items[1].error).toBe('Mês fechado');
    state = afterAttempt(state, '1:2026-11', { ok: true });
    expect(state.items.map((i) => i.key)).toEqual(['2:2026-11']);
  });

  it('pulados de outro mês somem', () => {
    const state = skip(skip(EMPTY, { key: '1:2026-10', condominiumId: 1, reason: '', at: '' }), { key: '2:2026-11', condominiumId: 1, reason: '', at: '' });
    expect(dropOldSkips(state, '2026-11').skips.map((s) => s.key)).toEqual(['2:2026-11']);
  });

  it('só falta de conexão conta como "sem internet"', () => {
    expect(isOffline(new ApiError(0, 'network', ''))).toBe(true);
    expect(isOffline(new ApiError(0, 'timeout', ''))).toBe(true);
    expect(isOffline(new ApiError(409, 'reading_conflict', ''))).toBe(false);
  });
});

describe('envio e foto', () => {
  it('manda só os campos com valor', () => {
    expect(readingFields({ meter_id: 3, competence: '2026-11', reading: '12,5', read_on: '2026-11-28', ocr_reading: null, notes: '', latitude: -23.5, longitude: null })).toEqual({
      meter_id: '3', competence: '2026-11', reading: '12,5', read_on: '2026-11-28', latitude: '-23.5',
    });
  });

  it('leva a moldura da tela para a foto (câmera cortando as sobras)', () => {
    // Tela 400×800, foto 3000×4000 (3:4): a foto sobra dos lados.
    const f = frameOnPhoto({ width: 400, height: 800 }, { width: 3000, height: 4000 }, { x: 40, y: 272, width: 320, height: 102 }, 0);
    expect(f.y).toBeCloseTo(0.34, 2);
    expect(f.height).toBeCloseTo(102 / 800, 3);
    expect(f.x).toBeGreaterThan(0.1);
    expect(f.x + f.width).toBeLessThan(0.9);
  });

  it('quadrado do relógio em volta da faixa dos números, sem sair da tela (ADR 0784)', () => {
    const sq = squareAround({ width: 400, height: 800 }, { x: 40, y: 272, width: 320, height: 102 });
    expect(sq).toEqual({ x: 40, y: 163, width: 320, height: 320 });
    // Foto 3000×4000: o quadrado vira um quadrado em pixels (mesma escala nos dois lados).
    const f = frameOnPhoto({ width: 400, height: 800 }, { width: 3000, height: 4000 }, sq, 0);
    expect(f.width * 3000).toBeCloseTo(f.height * 4000, 0);
    // Faixa no alto da tela: o quadrado encosta no topo em vez de sair.
    expect(squareAround({ width: 400, height: 800 }, { x: 40, y: 10, width: 320, height: 102 }).y).toBe(0);
  });
});
