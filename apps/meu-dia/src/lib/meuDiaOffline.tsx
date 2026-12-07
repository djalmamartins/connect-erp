import { useCallback, useMemo, useRef, useState, type ReactNode } from 'react';
import type { UploadFile } from '../api/client';
import type { EventStatus, NewTask, TeamApi } from '../api/team';
import { useAuth } from '../auth/AuthContext';
import { freshOrCopy } from './offlineCopy';
import type { OutboxItem } from './outbox';
import { OutboxProvider, useOutbox } from './OutboxContext';
import { meuDiaCopies, meuDiaOutbox } from './meuDiaStores';
import type { BoardPayload, MovePayload, PhotoPayload, CompletePayload, RoutinePayload, StatusPayload, TaskPayload } from './pendingRules';

/**
 * Meu Dia sem internet (ADR 0789). Vão pela caixa de saída: concluir, cancelar e reabrir compromisso, adiar, rotina
 * feita, tarefa nova e a vistoria já começada (situação e descrição do item, foto, concluir). Começar a vistoria
 * (check-in) e dar baixa em conta paga continuam só com internet.
 */
export * from './pendingRules';

export function MeuDiaOutbox({ children }: { children: ReactNode }) {
  const { api, me } = useAuth();
  const send = useCallback(
    (item: OutboxItem): Promise<unknown> => {
      const p = item.payload;
      switch (item.kind) {
        case 'status': {
          const x = p as StatusPayload;
          return api.setStatus(x.eventId, x.status);
        }
        case 'move': {
          const x = p as MovePayload;
          return api.moveEvent(x.eventId, x.date, x.start, x.end);
        }
        case 'routine': {
          const x = p as RoutinePayload;
          return api.checkRoutine({ routine: x.routine, condominium_id: x.condominium_id, period: x.period, done: x.done });
        }
        case 'task':
          return api.createTask((p as TaskPayload).task, item.id);
        case 'insp-board': {
          const x = p as BoardPayload;
          return x.legacy && (x.situation === 'ok' || x.situation === 'issue' || x.situation === 'not_applicable' || x.situation === 'pending')
            ? api.answer(x.inspectionId, x.itemId, x.situation, x.note)
            : api.board(x.inspectionId, x.itemId, { situation: x.situation, note: x.note });
        }
        case 'insp-photo': {
          const x = p as PhotoPayload;
          return api.addPhoto(x.inspectionId, x.itemId, item.files[0] as UploadFile, x.position ?? undefined, item.id);
        }
        case 'insp-complete': {
          const x = p as CompletePayload;
          return api.completeInspection(x.inspectionId, x.summary, item.id);
        }
        default:
          return Promise.reject(new Error(`Envio desconhecido: ${item.kind}`));
      }
    },
    [api],
  );
  return (
    <OutboxProvider userId={me?.id ?? null} storage={meuDiaOutbox} send={send}>
      {children}
    </OutboxProvider>
  );
}

/** Busca com cópia (o mesmo jeito do SAC): devolve a hora da cópia mostrada, null = ERP agora. */
export function useCopy(): { staleAt: string | null; withCopy<T>(key: string, fetcher: () => Promise<T>): Promise<T> } {
  const { me } = useAuth();
  const [staleAt, setStaleAt] = useState<string | null>(null);
  const meRef = useRef(me);
  meRef.current = me;
  const withCopy = useCallback(async <T,>(key: string, fetcher: () => Promise<T>): Promise<T> => {
    const { data, stale } = await freshOrCopy(meuDiaCopies, meRef.current?.id ?? null, key, fetcher);
    setStaleAt(stale);
    return data;
  }, []);
  return { staleAt, withCopy };
}

export const SAVED_TOAST = 'Sem internet: guardado no celular, vai sozinho';

/** Resposta de uma ação que ficou guardada no celular (não chegou ao ERP ainda). */
export function wasSaved(result: unknown): boolean {
  return typeof result === 'object' && result !== null && (result as { saved?: boolean }).saved === true;
}

/**
 * A API do app com as ações do dia passando pela caixa de saída: mesma forma de chamar, mesma resposta quando o sinal
 * ajuda; sem sinal, a resposta vem montada com o que foi pedido e `saved: true` (use wasSaved para o aviso).
 */
export function useOfflineApi(): TeamApi {
  const { api } = useAuth();
  const outbox = useOutbox();
  return useMemo<TeamApi>(
    () => ({
      ...api,
      async setStatus(id: number, status: EventStatus) {
        const r = await outbox.submit<{ id: number; status: EventStatus }>({ kind: 'status', label: status === 'completed' ? 'Concluir compromisso' : status === 'cancelled' ? 'Cancelar compromisso' : 'Reabrir compromisso', payload: { eventId: id, status } });
        return r.kind === 'sent' ? r.result : { id, status, saved: true };
      },
      async moveEvent(id: number, date: string, start: string, end?: string) {
        const r = await outbox.submit<{ id: number; starts_at: string; ends_at: string | null }>({ kind: 'move', label: `Adiar para ${date.split('-').reverse().join('/')} às ${start}`, payload: { eventId: id, date, start, ...(end ? { end } : {}) } });
        return r.kind === 'sent' ? r.result : { id, starts_at: `${date} ${start}:00`, ends_at: end ? `${date} ${end}:00` : null, saved: true };
      },
      async checkRoutine(body: { routine: string; condominium_id: number; period: string; done?: boolean }) {
        const payload = { ...body, done: body.done ?? true };
        const r = await outbox.submit<{ routine: string; condominium_id: number; period: string; done: boolean; title: string }>({ kind: 'routine', label: 'Rotina feita', payload });
        return r.kind === 'sent' ? r.result : { ...payload, title: '', saved: true };
      },
      async createTask(task: NewTask) {
        const r = await outbox.submit<{ id: number; recurrence_id?: number | null; created?: number }>({ kind: 'task', label: `Tarefa: ${task.title}`, payload: { task } });
        return r.kind === 'sent' ? r.result : { id: 0, saved: true };
      },
    }),
    [api, outbox],
  );
}
