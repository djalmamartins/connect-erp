import { ApiError } from '../src/api/client';
import { drop, EMPTY_OUTBOX, enqueue, isWaitingError, normalizeOutbox, retry, sendableItems, settle, uuid } from '../src/lib/outbox';

const item = (id: string) => ({ id, kind: 'answer', label: `Resposta ${id}`, ref: 'ticket:1', payload: { message: 'oi' }, files: [] });

describe('caixa de saída sem internet (ADR 0789)', () => {
  it('guarda na ordem; enviado sai; sem internet espera; recusado fica com o motivo', () => {
    let s = enqueue(enqueue(EMPTY_OUTBOX, item('a')), item('b'));
    expect(sendableItems(s).map((i) => i.id)).toEqual(['a', 'b']);
    s = settle(s, 'a', { ok: false, waiting: true, message: 'Sem conexão' });
    expect(s.items[0]).toMatchObject({ attempts: 1, error: null });
    s = settle(s, 'b', { ok: false, waiting: false, message: 'Chamado não encontrado.' });
    expect(sendableItems(s).map((i) => i.id)).toEqual(['a']);
    s = retry(s, 'b');
    expect(sendableItems(s).map((i) => i.id)).toEqual(['a', 'b']);
    s = settle(s, 'a', { ok: true });
    expect(s.items.map((i) => i.id)).toEqual(['b']);
    expect(drop(s, 'b').items).toEqual([]);
  });

  it('o mesmo id não entra duas vezes', () => {
    const s = enqueue(enqueue(EMPTY_OUTBOX, item('a')), item('a'));
    expect(s.items).toHaveLength(1);
  });

  it('só falta de conexão, servidor fora ou "ainda gravando" esperam', () => {
    expect(isWaitingError(new ApiError(0, 'network', ''))).toBe(true);
    expect(isWaitingError(new ApiError(0, 'timeout', ''))).toBe(true);
    expect(isWaitingError(new ApiError(409, 'in_progress', ''))).toBe(true);
    expect(isWaitingError(new ApiError(502, 'http_502', ''))).toBe(true);
    expect(isWaitingError(new ApiError(422, 'validation_failed', ''))).toBe(false);
    expect(isWaitingError(new ApiError(403, 'forbidden', ''))).toBe(false);
  });

  it('chave no formato UUID v4, aceita pelo ERP', () => {
    const id = uuid();
    expect(id).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
    expect(id).toMatch(/^[A-Za-z0-9-]{8,64}$/);
  });

  it('arquivo estragado ou de versão antiga não derruba o app', () => {
    expect(normalizeOutbox(null)).toEqual(EMPTY_OUTBOX);
    expect(normalizeOutbox({ userId: 2, items: [{ id: 'a', kind: 'open' }, { nada: 1 }] }).items).toHaveLength(1);
  });
});
