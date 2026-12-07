import type { RepeatFrequency, VisitCycle, VisitStatus } from '../api/team';

/**
 * Tarefas que se repetem e visitas da quinzena (ADR 0689): textos e cores do app, iguais aos do ERP
 * (MyDayRecurrence::label e VisitCycle no servidor). Repetir simplificado na ADR 0701.
 */
export const REPEAT_OPTIONS: { value: RepeatFrequency | 'none'; label: string }[] = [
  { value: 'none', label: 'Não repetir' },
  { value: 'daily', label: 'Todo dia' },
  { value: 'every_15_days', label: 'De 15 em 15 dias' },
  { value: 'every_30_days', label: 'De 30 em 30 dias' },
];

const EVERY: Record<RepeatFrequency, number> = { daily: 1, every_15_days: 15, every_30_days: 30 };

/**
 * As próximas datas contadas a partir do dia de início (ADR 0701), igual a MyDayRecurrence::dates no servidor:
 * início 20/11 de 15 em 15 dias = 20/11, 05/12, 20/12.
 */
export function nextDates(startIso: string | null, frequency: RepeatFrequency | 'none', count = 3): string[] {
  if (!startIso || frequency === 'none') return [];
  const [y, m, d] = startIso.split('-').map(Number);
  const out: string[] = [];
  for (let i = 0; i < count; i++) {
    const day = new Date(y!, (m ?? 1) - 1, (d ?? 1) + i * EVERY[frequency]);
    out.push(`${String(day.getDate()).padStart(2, '0')}/${String(day.getMonth() + 1).padStart(2, '0')}`);
  }
  return out;
}

export const VISIT_STATUS: Record<VisitStatus, { tone: 'success' | 'info' | 'muted' | 'danger' | 'warning'; icon: 'checkmark-circle' | 'time-outline' | 'calendar-outline' | 'alert-circle' | 'ellipse-outline' }> = {
  done: { tone: 'success', icon: 'checkmark-circle' },
  in_progress: { tone: 'info', icon: 'time-outline' },
  scheduled: { tone: 'muted', icon: 'calendar-outline' },
  late: { tone: 'danger', icon: 'alert-circle' },
  missing: { tone: 'warning', icon: 'ellipse-outline' },
  missed: { tone: 'danger', icon: 'alert-circle' },
};

function br(iso: string): string {
  return `${iso.slice(8, 10)}/${iso.slice(5, 7)}`;
}

/** Linha de baixo de cada prédio: quando foi ou está marcada a visita e há quantos dias foi a última. */
export function visitSubtitle(row: VisitCycle['rows'][number]): string {
  const parts: string[] = [row.status_label];
  if (row.status === 'done' && row.done_at) parts.push(`em ${br(row.done_at.slice(0, 10))}`);
  else if (row.visit) parts.push(`${br(row.visit.date)} às ${row.visit.start}${row.visit.person ? ` · ${row.visit.person}` : ''}`);
  if (row.status !== 'done') parts.push(row.last_visit_at ? `última há ${row.days_since_last ?? 0} dias` : 'nunca visitado');
  return parts.join(' · ');
}

/** "8 de 12 visitados · faltam 4 · 3 dias úteis" */
export function cycleHeadline(c: VisitCycle): string {
  const s = c.summary;
  const parts = [`${s.done} de ${s.total} visitados`];
  const open = s.missing + s.late;
  if (open > 0) parts.push(c.period.closed ? `${s.missing} ficaram sem visita` : `faltam ${s.total - s.done}`);
  if (!c.period.closed) parts.push(c.period.business_days_left === 1 ? '1 dia útil' : `${c.period.business_days_left} dias úteis`);
  return parts.join(' · ');
}

const WEEK = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];

/**
 * Selo à direita de cada prédio nas Visitas da quinzena (ADR 0794): a visita marcada com dia e hora ("Hoje 14:00",
 * "Amanhã 10:00", "qua 09/12 10:00") ou a situação ("Visitado", "Falta marcar").
 */
export function visitBadge(row: VisitCycle['rows'][number], today: string): string {
  if (row.status !== 'done' && row.visit) {
    const { date, start } = row.visit;
    const [y, m, d] = date.split('-').map(Number);
    const [ty, tm, td] = today.split('-').map(Number);
    const diff = Math.round((new Date(y!, m! - 1, d!).getTime() - new Date(ty!, tm! - 1, td!).getTime()) / 86_400_000);
    if (diff === 0) return `Hoje ${start}`;
    if (diff === 1) return `Amanhã ${start}`;
    return `${WEEK[new Date(y!, m! - 1, d!).getDay()]} ${br(date)} ${start}`;
  }
  return row.status_label;
}

/** Linha de baixo do prédio no desenho de 07/12: endereço curto e há quantos dias foi a última visita. */
export function visitLine(row: VisitCycle['rows'][number]): string {
  const where = row.address.split('·').pop()?.trim() || row.address;
  if (row.status === 'done' && row.done_at) return [where, `visitado em ${br(row.done_at.slice(0, 10))}`].filter(Boolean).join(' · ');
  return [where, row.last_visit_at ? `última há ${row.days_since_last ?? 0} dias` : 'nunca visitado'].filter(Boolean).join(' · ');
}
