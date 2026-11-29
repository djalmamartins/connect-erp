import type { Inspection, InspectionItem, InspectionResult, InspectionSituation } from '../api/team';

/**
 * Regras puras da vistoria no app (ADR 0663). As mesmas do servidor (InspectionService::complete), para o app
 * avisar antes de mandar: todo item respondido e foto nos itens que pedem foto (menos "Não se aplica").
 */

export const RESULT_LABEL: Record<InspectionResult, string> = {
  ok: 'Conforme',
  issue: 'Com problema',
  not_applicable: 'Não se aplica',
  pending: 'Pendente',
};

export function answered(items: InspectionItem[]): number {
  return items.filter((i) => i.result !== 'pending').length;
}

export function needsPhoto(item: InspectionItem): boolean {
  return item.requires_photo && item.result !== 'not_applicable' && item.photos.length === 0;
}

/** O que ainda falta para concluir, na ordem dos itens. */
export function blockers(items: InspectionItem[]): string[] {
  const out: string[] = [];
  for (const i of items) {
    if (i.result === 'pending') out.push(`Responda: ${i.label}`);
    else if (needsPhoto(i)) out.push(`Foto obrigatória: ${i.label}`);
  }
  return out;
}

/** Itens agrupados pela seção do modelo, na ordem em que aparecem. */
export function bySection(items: InspectionItem[]): { section: string; items: InspectionItem[] }[] {
  const groups: { section: string; items: InspectionItem[] }[] = [];
  for (const item of [...items].sort((a, b) => a.position - b.position)) {
    const name = item.section.trim() || 'Itens';
    const last = groups[groups.length - 1];
    if (last && last.section === name) last.items.push(item);
    else groups.push({ section: name, items: [item] });
  }
  return groups;
}

/** "Com problema" pede descrição de pelo menos 3 letras (igual ao servidor). */
export function noteError(result: InspectionSituation, note: string): string | null {
  if (needsNote(result) && note.trim().length < 3) return 'Descreva o problema encontrado.';
  if (note.trim().length > 1000) return 'Use no máximo 1000 caracteres.';
  return null;
}

export function checkinLabel(i: Pick<Inspection, 'checkin'>): string {
  switch (i.checkin.status) {
    case 'inside':
      return 'Check-in no condomínio';
    case 'outside':
      return `Check-in a ${Math.round(i.checkin.distance_m ?? 0)} m do condomínio`;
    case 'no_reference':
      return 'Check-in feito (o condomínio ainda não tem a localização cadastrada)';
    default:
      return 'Check-in sem localização do aparelho';
  }
}

/** Caminho da foto na API; servidores antigos não mandam api_path, então o app monta o mesmo endereço. */
export function photoPath(inspectionId: number, photo: { id: number; api_path?: string }): string {
  return photo.api_path ?? `/inspections/${inspectionId}/photos/${photo.id}`;
}

/** Motivo do cancelamento (ADR 0676): as mesmas regras do servidor, 5 a 1000 caracteres. */
export function cancelReasonError(reason: string): string | null {
  const n = reason.trim().length;
  if (n < 5) return 'Explique por que a vistoria foi cancelada.';
  if (n > 1000) return 'Use no máximo 1000 caracteres.';
  return null;
}

/** Na vistoria concluída, "Só os problemas" mostra só os itens Com problema (ADR 0677). */
export function visibleItems<T extends Pick<InspectionItem, 'result' | 'situation'>>(items: T[], onlyIssues: boolean): T[] {
  return onlyIssues ? items.filter((i) => isOpenIssue(i)) : items;
}

/* ---- Quadro da vistoria, igual ao checklist de chegada (ADR 0723) ---- */

export const SITUATION_LABEL: Record<InspectionSituation, string> = {
  pending: 'A verificar',
  ok: 'Conforme',
  issue: 'Com problema',
  in_progress: 'Em andamento',
  resolved: 'Resolvido',
  not_applicable: 'Não se aplica',
};

/** Cor de cada situação, as mesmas do quadro do ERP. */
export const SITUATION_COLOR: Record<InspectionSituation, string> = {
  pending: '#7d8c85',
  ok: '#1f9d63',
  issue: '#d92d36',
  in_progress: '#d98a12',
  resolved: '#12805c',
  not_applicable: '#9fb0a8',
};

/** Situação do item; servidor antigo sem o quadro usa o resultado da visita. */
export function situationOf(item: Pick<InspectionItem, 'result' | 'situation'>): InspectionSituation {
  return item.situation ?? item.result;
}

/** Problema ainda não resolvido (Com problema ou Em andamento). */
export function isOpenIssue(item: Pick<InspectionItem, 'result' | 'situation'>): boolean {
  const s = situationOf(item);
  return s === 'issue' || s === 'in_progress';
}

/** Opções do item: na visita, todas menos A verificar; concluída, só o andamento do problema. */
export function choicesFor(status: Inspection['status'], item: Pick<InspectionItem, 'result'>): InspectionSituation[] {
  if (status === 'completed') return item.result === 'issue' ? ['issue', 'in_progress', 'resolved'] : [];
  if (status !== 'in_progress') return [];
  return ['ok', 'issue', 'in_progress', 'resolved', 'not_applicable'];
}

/** Situações que pedem a descrição do problema. */
export function needsNote(s: InspectionSituation): boolean {
  return s === 'issue' || s === 'in_progress' || s === 'resolved';
}

/** "Ana e Rafael · resolver até 12/12 · Meu Dia 05/12" — quem cuida do item, para a linha do cartão. */
export function crewLine(item: Pick<InspectionItem, 'responsible' | 'team' | 'due_date' | 'work_date' | 'in_my_day'>): string | null {
  const names = [item.responsible?.name, ...(item.team ?? []).map((m) => m.name)].filter((n): n is string => !!n);
  const parts: string[] = [];
  if (names.length > 0) parts.push(names.length > 1 ? `${names.slice(0, -1).join(', ')} e ${names[names.length - 1]}` : names[0]);
  const br = (d: string) => `${d.slice(8, 10)}/${d.slice(5, 7)}`;
  if (item.due_date) parts.push(`resolver até ${br(item.due_date)}`);
  const scheduled = item.in_my_day || (item.team ?? []).some((m) => m.in_my_day);
  if (scheduled && item.work_date) parts.push(`Meu Dia ${br(item.work_date)}`);
  return parts.length > 0 ? parts.join(' · ') : null;
}
