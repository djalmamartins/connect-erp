import type { VisitCycle } from '../src/api/team';
import { REPEAT_OPTIONS, cycleHeadline, nextDates, visitBadge, visitLine, visitSubtitle } from '../src/lib/repeat';

describe('tarefas que se repetem (ADR 0701)', () => {
  it('só as quatro opções, começando em Não repetir', () => {
    expect(REPEAT_OPTIONS.map((o) => o.label)).toEqual(['Não repetir', 'Todo dia', 'De 15 em 15 dias', 'De 30 em 30 dias']);
    expect(REPEAT_OPTIONS[0]!.value).toBe('none');
  });

  it('conta a partir do dia de início', () => {
    expect(nextDates('2026-11-20', 'every_15_days')).toEqual(['20/11', '05/12', '20/12']);
    expect(nextDates('2026-11-20', 'every_30_days')).toEqual(['20/11', '20/12', '19/01']);
    expect(nextDates('2026-12-30', 'daily')).toEqual(['30/12', '31/12', '01/01']);
    expect(nextDates(null, 'daily')).toEqual([]);
    expect(nextDates('2026-11-20', 'none')).toEqual([]);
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

describe('selo e linha dos prédios (ADR 0797)', () => {
  const base = { condominium_id: 1, condominium: 'Edifício Mangabeiras', address: 'Rua Professor Estêvão Pinto, 1240 · Serra', status: 'scheduled' as const, status_label: 'Marcado', done_at: null, inspection_id: null, open_inspection_id: null, visit: { id: 1, date: '2026-12-07', start: '14:00', person_id: 7, person: 'Juliana Ferreira Costa' }, last_visit_at: '2026-11-19', days_since_last: 18 };
  it('mostra o dia e a hora da visita marcada', () => {
    expect(visitBadge(base, '2026-12-07')).toBe('Hoje 14:00');
    expect(visitBadge(base, '2026-12-06')).toBe('Amanhã 14:00');
    expect(visitBadge({ ...base, visit: { ...base.visit, date: '2026-12-09', start: '10:00' } }, '2026-12-07')).toBe('qua 09/12 10:00');
  });
  it('sem visita marcada, mostra a situação', () => {
    expect(visitBadge({ ...base, status: 'missing', status_label: 'Falta marcar', visit: null }, '2026-12-07')).toBe('Falta marcar');
    expect(visitBadge({ ...base, status: 'done', status_label: 'Visitado', done_at: '2026-12-03 10:40:00' }, '2026-12-07')).toBe('Visitado');
  });
  it('linha com o bairro e a última visita', () => {
    expect(visitLine(base)).toBe('Serra · última há 18 dias');
    expect(visitLine({ ...base, status: 'done', done_at: '2026-12-03 10:40:00' })).toBe('Serra · visitado em 03/12');
    expect(visitLine({ ...base, last_visit_at: null, days_since_last: null })).toBe('Serra · nunca visitado');
  });
});
