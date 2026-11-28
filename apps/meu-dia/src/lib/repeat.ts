import type { RepeatFrequency, VisitCycle, VisitStatus } from '../api/team';

/**
 * Tarefas que se repetem e visitas da quinzena (ADR 0689): textos e cores do app, iguais aos do ERP
 * (MyDayRecurrence::label e VisitCycle no servidor).
 */
const WEEKDAYS = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];

function weekdayOf(iso: string): string {
  const [y, m, d] = iso.split('-').map(Number);
  return WEEKDAYS[new Date(y!, (m ?? 1) - 1, d ?? 1).getDay()]!;
}

/** "Não repete", "Todo dia", "De segunda a sexta", "Toda sexta-feira", "Sexta sim, sexta não", "Todo dia 28 do mês". */
export function repeatOptions(dateIso: string | null): { value: RepeatFrequency | 'none'; label: string }[] {
  const weekday = dateIso ? weekdayOf(dateIso) : null;
  const day = dateIso ? Number(dateIso.slice(8, 10)) : null;
  const every = weekday ? (weekday === 'sábado' || weekday === 'domingo' ? `Todo ${weekday}` : `Toda ${weekday}`) : 'Toda semana';
  return [
    { value: 'none', label: 'Não repete' },
    { value: 'daily', label: 'Todo dia' },
    { value: 'weekdays', label: 'De segunda a sexta' },
    { value: 'weekly', label: every },
    { value: 'biweekly', label: weekday ? `${weekday.replace('-feira', '')} sim, ${weekday.replace('-feira', '')} não` : 'A cada 2 semanas' },
    { value: 'monthly', label: day ? `Todo dia ${day} do mês` : 'Todo mês' },
  ];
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
