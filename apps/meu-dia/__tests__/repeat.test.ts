import type { VisitCycle } from '../src/api/team';
import { cycleHeadline, repeatOptions, visitSubtitle } from '../src/lib/repeat';

describe('tarefas que se repetem (ADR 0689)', () => {
  it('mostra as opções com o dia escolhido', () => {
    const labels = repeatOptions('2026-11-28').map((o) => o.label);
    expect(labels).toEqual(['Não repete', 'Todo dia', 'De segunda a sexta', 'Todo sábado', 'sábado sim, sábado não', 'Todo dia 28 do mês']);
    expect(repeatOptions('2026-11-27')[3]!.label).toBe('Toda sexta-feira');
    expect(repeatOptions('2026-11-27')[4]!.label).toBe('sexta sim, sexta não');
    expect(repeatOptions(null)[5]!.label).toBe('Todo mês');
  });
});

describe('visitas da quinzena (ADR 0689)', () => {
  const base: VisitCycle = {
    period: { key: '2026-11-2', half: 2, start: '2026-11-16', end: '2026-11-30', label: '2ª quinzena', previous: '2026-11-1', next: '2026-12-1', closed: false, current: true, business_days_left: 3 },
    summary: { total: 12, done: 8, in_progress: 0, scheduled: 2, late: 0, missing: 2, percent: 66 },
    rows: [],
    can_schedule: true,
    can_schedule_team: false,
  };
  const row = (over: Partial<VisitCycle['rows'][number]>): VisitCycle['rows'][number] => ({
    condominium_id: 1, condominium: 'Solar', address: '', status: 'missing', status_label: 'Falta', done_at: null, inspection_id: null,
    open_inspection_id: null, visit: null, last_visit_at: '2026-11-02 10:00:00', days_since_last: 26, ...over,
  });

  it('resume a quinzena', () => {
    expect(cycleHeadline(base)).toBe('8 de 12 visitados · faltam 4 · 3 dias úteis');
    expect(cycleHeadline({ ...base, period: { ...base.period, closed: true }, summary: { ...base.summary, done: 10, scheduled: 0 } })).toBe('10 de 12 visitados · 2 ficaram sem visita');
  });

  it('descreve cada prédio', () => {
    expect(visitSubtitle(row({}))).toBe('Falta · última há 26 dias');
    expect(visitSubtitle(row({ status: 'done', status_label: 'Feita', done_at: '2026-11-18 10:00:00' }))).toBe('Feita · em 18/11');
    expect(visitSubtitle(row({ status: 'scheduled', status_label: 'Agendada', last_visit_at: null, visit: { id: 1, date: '2026-11-30', start: '09:00', person_id: 2, person: 'Bia' } })))
      .toBe('Agendada · 30/11 às 09:00 · Bia · nunca visitado');
  });
});
