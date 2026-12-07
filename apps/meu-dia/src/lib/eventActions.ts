import { router } from 'expo-router';
import { ApiError } from '../api/client';
import type { DayEvent, EventStatus, TeamApi } from '../api/team';
import { dialog } from '../ui/Dialog';
import { copyParams, postponeOptions, shortDay } from './day';
import { SAVED_TOAST, wasSaved } from './meuDiaOffline';

/**
 * O menu de um compromisso, igual em Hoje e na Semana (ADR 0670): concluir, cancelar, reabrir e adiar
 * (ADR 0668: atalhos rápidos ou outro dia e hora) e repetir em outro dia (ADR 0679). Na visita a um prédio, abre o Painel da visita;
 * na tarefa que se repete, Parar de repetir (ADR 0689). Depois de mudar, chama reload para a tela atualizar.
 */
export async function eventActions(api: TeamApi, event: DayEvent, today: string, reload: () => Promise<void>): Promise<void> {
  const done = event.status === 'completed';
  const options: { label: string; status: EventStatus; danger?: boolean }[] =
    event.status === 'scheduled'
      ? [
          { label: 'Concluir', status: 'completed' },
          { label: 'Cancelar', status: 'cancelled', danger: true },
        ]
      : [{ label: done ? 'Reabrir' : 'Marcar de novo', status: 'scheduled' }];
  const canMove = event.status === 'scheduled';
  const canPanel = event.type === 'visit' && !!event.condominium_id;
  const canStop = !!event.recurrence_id;
  const choice = await dialog.choose({
    title: event.title,
    message: [shortDay(event.starts_at.slice(0, 10)) + ' · ' + event.start + (event.end ? `–${event.end}` : ''), event.repeat_label ? `Repete: ${event.repeat_label}` : null, event.shift_label ? `${event.shift_label} (fim de semana e feriado vão para o dia útil anterior)` : null, event.condominium, event.protocol ? `Chamado ${event.protocol}` : null, event.description || null]
      .filter(Boolean)
      .join('\n'),
    options: [
      ...options.map((o) => ({ label: o.label, danger: o.danger, icon: o.status === 'completed' ? ('checkmark-circle-outline' as const) : o.status === 'cancelled' ? ('close-circle-outline' as const) : ('refresh' as const) })),
      ...(canMove ? [{ label: 'Adiar ou mudar o horário', icon: 'time-outline' as const }] : []),
      { label: 'Repetir em outro dia', icon: 'copy-outline' as const },
      ...(canPanel ? [{ label: 'Painel da visita', icon: 'business-outline' as const }] : []),
      ...(canStop ? [{ label: 'Parar de repetir', icon: 'stop-circle-outline' as const, danger: true }] : []),
    ],
  });
  if (choice === null) return;
  const extra = choice - options.length - (canMove ? 1 : 0) - 1;
  if (canPanel && extra === 0) {
    router.push({ pathname: '/visita/[id]', params: { id: String(event.condominium_id) } });
    return;
  }
  if (canStop && extra === (canPanel ? 1 : 0)) {
    await stopRepeating(api, event, reload);
    return;
  }
  if (canMove && choice === options.length) {
    await postpone(api, event, today, reload);
    return;
  }
  if (choice === options.length + (canMove ? 1 : 0)) {
    router.navigate({ pathname: '/nova', params: copyParams(event, today) });
    return;
  }
  try {
    const r = await api.setStatus(event.id, options[choice]!.status);
    dialog.toast(wasSaved(r) ? SAVED_TOAST : options[choice]!.status === 'completed' ? 'Concluída' : options[choice]!.status === 'cancelled' ? 'Cancelada' : 'Reaberta');
    await reload();
  } catch (e) {
    await dialog.notice({ title: 'Não deu certo', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
  }
}

async function postpone(api: TeamApi, event: DayEvent, today: string, reload: () => Promise<void>): Promise<void> {
  // Fim de semana e feriado (ADR 0771): primeiro atalho, passar para o próximo dia útil depois do dia original (a segunda).
  const forward = event.can_push_forward && event.push_to ? [{ label: `Passar para ${shortDay(event.push_to)}`, date: event.push_to, start: event.start }] : [];
  const shortcuts = [...forward, ...postponeOptions(event, today).filter((o) => !forward.some((f) => f.date === o.date && f.start === o.start))];
  const choice = await dialog.choose({
    title: 'Adiar para quando?',
    message: event.title,
    options: [...shortcuts.map((o) => ({ label: o.label, icon: 'arrow-forward-circle-outline' as const })), { label: 'Outro dia e hora', icon: 'calendar-outline' as const }],
  });
  if (choice === null) return;
  const pick = shortcuts[choice];
  if (!pick) {
    const day = event.starts_at.slice(0, 10);
    router.push({ pathname: '/adiar/[id]', params: { id: String(event.id), title: event.title, date: day < today ? today : day, start: event.start } });
    return;
  }
  try {
    const r = await api.moveEvent(event.id, pick.date, pick.start);
    dialog.toast(wasSaved(r) ? SAVED_TOAST : `Adiado para ${shortDay(pick.date)} às ${pick.start}`);
    await reload();
  } catch (e) {
    await dialog.notice({ title: 'Não deu para adiar', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
  }
}

/** Parar de repetir (ADR 0689): some das datas futuras; o que já passou fica. */
async function stopRepeating(api: TeamApi, event: DayEvent, reload: () => Promise<void>): Promise<void> {
  const ok = await dialog.confirm({
    title: 'Parar de repetir?',
    message: `"${event.title}" deixa de entrar sozinha${event.repeat_label ? ` (${event.repeat_label.toLowerCase()})` : ''}. As datas de amanhã em diante saem da agenda; o que já passou fica.`,
    confirm: 'Parar de repetir',
  });
  if (!ok) return;
  try {
    const r = await api.stopRecurrence(event.recurrence_id!);
    dialog.toast(r.removed > 0 ? `Não se repete mais (${r.removed} ${r.removed === 1 ? 'data saiu' : 'datas saíram'})` : 'Não se repete mais');
    await reload();
  } catch (e) {
    await dialog.notice({ title: 'Não deu certo', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
  }
}
