import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { ApiError, type UploadFile } from '../api/client';
import { drop, EMPTY_OUTBOX, enqueue, isWaitingError, retry as retryIn, sendableItems, settle, uuid, type OutboxItem, type OutboxState, type outboxStorage } from './outbox';
import { useAutoSend } from './useAutoSend';

/**
 * Caixa de saída na tela (ADR 0789): `submit` tenta mandar na hora; sem sinal, guarda no celular e devolve 'saved'.
 * Erro do ERP na hora (validação, sem permissão) sobe como antes, para a pessoa corrigir no formulário.
 * O que ficou guardado vai sozinho (useAutoSend), na ordem, e para na primeira falta de conexão.
 * Este arquivo é igual nos apps da equipe: copiar sem mudar.
 */

export type Sender = (item: OutboxItem) => Promise<unknown>;
export type Storage = ReturnType<typeof outboxStorage>;

export type NewItem = { kind: string; label: string; ref?: string | null; payload: Record<string, unknown>; files?: UploadFile[] };

type OutboxValue = {
  state: OutboxState;
  waiting: number;
  submit<T>(item: NewItem): Promise<{ kind: 'sent'; result: T } | { kind: 'saved'; id: string }>;
  sendAll(): Promise<{ sent: number; failed: number; waiting: number }>;
  discard(id: string): void;
  retry(id: string): void;
  forRef(ref: string): OutboxItem[];
};

const OutboxContext = createContext<OutboxValue | null>(null);

export function OutboxProvider({ userId, storage, send, onSent, children }: { userId: number | null; storage: Storage; send: Sender; onSent?: (item: OutboxItem, result: unknown) => void; children: ReactNode }) {
  const [state, setState] = useState<OutboxState>(EMPTY_OUTBOX);
  const ref = useRef<OutboxState>(EMPTY_OUTBOX);
  const sending = useRef(false);
  const sendRef = useRef(send);
  sendRef.current = send;
  const onSentRef = useRef(onSent);
  onSentRef.current = onSent;

  const commit = useCallback(
    (next: OutboxState) => {
      ref.current = next;
      setState(next);
      storage.write(next);
    },
    [storage],
  );

  // Caixa guardada no celular; de outra pessoa (outro login neste aparelho) começa do zero.
  useEffect(() => {
    if (userId === null) {
      ref.current = EMPTY_OUTBOX;
      setState(EMPTY_OUTBOX);
      return;
    }
    void (async () => {
      const saved = await storage.read();
      commit(saved.userId === null || saved.userId === userId ? { ...saved, userId } : { ...EMPTY_OUTBOX, userId });
    })();
  }, [userId, storage, commit]);

  const attempt = useCallback(
    async (item: OutboxItem): Promise<'sent' | 'waiting' | 'failed'> => {
      try {
        const result = await sendRef.current(item);
        storage.dropFiles(item.files);
        commit(settle(ref.current, item.id, { ok: true }));
        onSentRef.current?.(item, result);
        return 'sent';
      } catch (e) {
        const waiting = isWaitingError(e);
        commit(settle(ref.current, item.id, { ok: false, waiting, message: e instanceof ApiError ? e.message : 'Não foi possível enviar.' }));
        return waiting ? 'waiting' : 'failed';
      }
    },
    [commit, storage],
  );

  const sendAll = useCallback(async () => {
    const result = { sent: 0, failed: 0, waiting: 0 };
    if (sending.current) return { ...result, waiting: sendableItems(ref.current).length };
    sending.current = true;
    try {
      for (const item of sendableItems(ref.current)) {
        const r = await attempt(item);
        if (r === 'sent') result.sent++;
        else if (r === 'failed') result.failed++;
        else break;
      }
    } finally {
      sending.current = false;
    }
    result.waiting = sendableItems(ref.current).length;
    return result;
  }, [attempt]);

  const waiting = sendableItems(state).length;
  useAutoSend(waiting, sendAll, userId !== null && state.userId === userId);

  const value = useMemo<OutboxValue>(
    () => ({
      state,
      waiting,
      async submit<T>(input: NewItem) {
        const id = uuid();
        const base = { id, kind: input.kind, label: input.label, ref: input.ref ?? null, payload: input.payload, files: input.files ?? [] };
        // Já tem coisa esperando: entra no fim da fila para manter a ordem (a foto antes do Concluir) e a fila anda.
        if (sendableItems(ref.current).length > 0) {
          commit(enqueue(ref.current, { ...base, files: storage.keepFiles(id, base.files) }));
          void sendAll();
          return { kind: 'saved' as const, id };
        }
        // Na hora: se o sinal ajudar, vai direto, com a mesma chave que teria na caixa.
        try {
          const result = (await sendRef.current({ ...base, savedAt: new Date().toISOString(), attempts: 0, error: null })) as T;
          return { kind: 'sent' as const, result };
        } catch (e) {
          if (!isWaitingError(e)) throw e;
        }
        commit(enqueue(ref.current, { ...base, files: storage.keepFiles(id, base.files) }));
        return { kind: 'saved' as const, id };
      },
      sendAll,
      discard(id) {
        const item = ref.current.items.find((i) => i.id === id);
        if (item) storage.dropFiles(item.files);
        commit(drop(ref.current, id));
      },
      retry(id) {
        commit(retryIn(ref.current, id));
        void sendAll();
      },
      forRef: (r) => state.items.filter((i) => i.ref === r),
    }),
    [state, waiting, sendAll, commit, storage],
  );
  return <OutboxContext.Provider value={value}>{children}</OutboxContext.Provider>;
}

export function useOutbox(): OutboxValue {
  const value = useContext(OutboxContext);
  if (!value) throw new Error('useOutbox fora do OutboxProvider');
  return value;
}
