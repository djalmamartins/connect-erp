import type { Day, Inspection } from '../src/api/team';
import { EMPTY_OUTBOX, enqueue, settle, type OutboxItem } from '../src/lib/outbox';
import { dayWithPending, inspectionRef, inspectionWithPending } from '../src/lib/pendingRules';

const ev = (id: number) => ({ id, status: 'scheduled', title: `T${id}` }) as unknown as Day['events'][number];
const day = { events: [ev(1), ev(2)], week_events: [ev(1)] } as unknown as Day;

const box = (...items: Omit<OutboxItem, 'attempts' | 'error' | 'savedAt'>[]) => items.reduce((s, i) => enqueue(s, i), EMPTY_OUTBOX);

describe('Meu Dia sem internet (ADR 0789)', () => {
  it('compromisso concluído sem sinal já aparece concluído; recusado pelo ERP volta ao que era', () => {
    let s = box({ id: 'a', kind: 'status', label: '', ref: null, payload: { eventId: 2, status: 'completed' }, files: [] });
    const shown = dayWithPending(day, s.items);
    expect(shown.events.map((e) => e.status)).toEqual(['scheduled', 'completed']);
    expect(shown.week_events[0].status).toBe('scheduled');
    s = settle(s, 'a', { ok: false, waiting: false, message: 'Sem acesso' });
    expect(dayWithPending(day, s.items)).toBe(day);
  });

  it('vistoria com resposta e foto guardadas: conta como respondida e com foto', () => {
    const insp = {
      id: 9,
      items: [{ id: 5, label: 'Portão', requires_photo: true, result: 'pending', note: null, photos: [], situation: 'pending' }],
    } as unknown as Inspection;
    const s = box(
      { id: 'b', kind: 'insp-board', label: '', ref: inspectionRef(9), payload: { inspectionId: 9, itemId: 5, situation: 'issue', note: 'Ferrugem', legacy: false }, files: [] },
      { id: 'c', kind: 'insp-photo', label: '', ref: inspectionRef(9), payload: { inspectionId: 9, itemId: 5, position: null }, files: [{ uri: 'file:///x.jpg', name: 'x.jpg', type: 'image/jpeg' }] },
      { id: 'd', kind: 'insp-board', label: '', ref: inspectionRef(8), payload: { inspectionId: 8, itemId: 5, situation: 'ok', note: '', legacy: false }, files: [] },
    );
    const item = inspectionWithPending(insp, s.items).items[0];
    expect(item).toMatchObject({ result: 'issue', situation: 'issue', note: 'Ferrugem' });
    expect(item.photos).toEqual([{ id: -1, url: 'file:///x.jpg', created_at: expect.any(String) }]);
  });

  it('situação do quadro em andamento conta como problema para o servidor antigo', () => {
    const insp = { id: 1, items: [{ id: 2, result: 'pending', note: null, photos: [] }] } as unknown as Inspection;
    const s = box({ id: 'e', kind: 'insp-board', label: '', ref: inspectionRef(1), payload: { inspectionId: 1, itemId: 2, situation: 'in_progress', note: 'x', legacy: true }, files: [] });
    const item = inspectionWithPending(insp, s.items).items[0];
    expect(item.result).toBe('issue');
    expect(item.situation).toBeUndefined();
  });
});
