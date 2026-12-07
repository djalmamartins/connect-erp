import { useCallback, useRef, useState, type ReactNode } from 'react';
import type { NewTicket } from '../api/sac';
import type { UploadFile } from '../api/client';
import { useAuth } from '../auth/AuthContext';
import { freshOrCopy } from './offlineCopy';
import type { OutboxItem } from './outbox';
import { sacCopies, sacOutbox } from './sacStores';
import { OutboxProvider } from './OutboxContext';

/**
 * SAC sem internet (ADR 0789): caixa de saída com o chamado novo e a resposta (com fotos) e cópia da Fila, do chamado
 * e das listas do Novo chamado. Tudo some ao sair da conta.
 */

export type OpenPayload = { input: NewTicket };
export type AnswerPayload = { ticketId: number; protocol: string; message: string; internal: boolean; resolve: boolean; timeSpent: number };

export function ticketRef(id: number): string {
  return `ticket:${id}`;
}

export function SacOutbox({ children }: { children: ReactNode }) {
  const { api, me } = useAuth();
  const send = useCallback(
    (item: OutboxItem) => {
      if (item.kind === 'open') {
        const p = item.payload as OpenPayload;
        return api.open(p.input, item.files as UploadFile[], item.id);
      }
      if (item.kind === 'answer') {
        const p = item.payload as AnswerPayload;
        return api.answer(p.ticketId, p.message, p.internal, p.resolve, item.files as UploadFile[], p.timeSpent, item.id);
      }
      return Promise.reject(new Error(`Envio desconhecido: ${item.kind}`));
    },
    [api],
  );
  return (
    <OutboxProvider userId={me?.id ?? null} storage={sacOutbox} send={send}>
      {children}
    </OutboxProvider>
  );
}

/**
 * Busca com cópia: devolve a função que embrulha o GET e a hora da cópia mostrada (null = ERP agora).
 * Com internet, guarda a resposta; sem internet, devolve a cópia.
 */
export function useCopy(): { staleAt: string | null; withCopy<T>(key: string, fetcher: () => Promise<T>): Promise<T> } {
  const { me } = useAuth();
  const [staleAt, setStaleAt] = useState<string | null>(null);
  const meRef = useRef(me);
  meRef.current = me;
  const withCopy = useCallback(async <T,>(key: string, fetcher: () => Promise<T>): Promise<T> => {
    const { data, stale } = await freshOrCopy(sacCopies, meRef.current?.id ?? null, key, fetcher);
    setStaleAt(stale);
    return data;
  }, []);
  return { staleAt, withCopy };
}
