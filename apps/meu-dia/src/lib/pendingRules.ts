import type { Day, EventStatus, Inspection, InspectionSituation, NewTask } from '../api/team';
import type { OutboxItem } from './outbox';

/** O que vai na caixa de saída do Meu Dia (ADR 0789) e como a tela mostra o que ainda está no celular. Regras puras. */
export type StatusPayload = { eventId: number; status: EventStatus };
export type MovePayload = { eventId: number; date: string; start: string; end?: string };
export type RoutinePayload = { routine: string; condominium_id: number; period: string; done: boolean };
export type TaskPayload = { task: NewTask };
export type BoardPayload = { inspectionId: number; itemId: number; situation: InspectionSituation; note: string; legacy: boolean };
export type PhotoPayload = { inspectionId: number; itemId: number; position: { latitude: number; longitude: number } | null };
export type CompletePayload = { inspectionId: number; summary: string };

export const inspectionRef = (id: number) => `inspection:${id}`;

/** O dia como vai ficar: os compromissos com a situação guardada no celular já aparecem mudados. Regra pura. */
export function dayWithPending(day: Day, items: OutboxItem[]): Day {
  const status = new Map<number, EventStatus>();
  for (const i of items) {
    if (i.kind === 'status' && i.error === null) {
      const x = i.payload as StatusPayload;
      status.set(x.eventId, x.status);
    }
  }
  if (status.size === 0) return day;
  const patch = (e: Day['events'][number]) => (status.has(e.id) ? { ...e, status: status.get(e.id)! } : e);
  return { ...day, events: day.events.map(patch), week_events: day.week_events.map(patch) };
}

/** A vistoria como vai ficar: situação, descrição e fotos guardadas no celular por cima da cópia. Regra pura. */
export function inspectionWithPending(insp: Inspection, items: OutboxItem[]): Inspection {
  const mine = items.filter((i) => i.ref === inspectionRef(insp.id) && i.error === null);
  if (mine.length === 0) return insp;
  let result: Inspection = insp;
  for (const i of mine) {
    if (i.kind === 'insp-board') {
      const x = i.payload as BoardPayload;
      result = {
        ...result,
        items: result.items.map((it) =>
          it.id === x.itemId
            ? { ...it, note: x.note, situation: it.situation === undefined ? undefined : x.situation, result: x.situation === 'in_progress' || x.situation === 'resolved' ? 'issue' : x.situation }
            : it,
        ),
      };
    }
    if (i.kind === 'insp-photo') {
      const x = i.payload as PhotoPayload;
      // Foto guardada conta para "foto obrigatória"; id negativo = ainda no celular (a miniatura usa o arquivo local).
      result = {
        ...result,
        items: result.items.map((it) => (it.id === x.itemId ? { ...it, photos: [...it.photos, { id: -(it.photos.length + 1), url: i.files[0]?.uri ?? '', created_at: i.savedAt }] } : it)),
      };
    }
  }
  return result;
}

