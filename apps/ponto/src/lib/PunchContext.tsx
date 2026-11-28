import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { AppState } from 'react-native';
import { ApiError } from '../api/client';
import type { Receipt } from '../api/ponto';
import { useAuth } from '../auth/AuthContext';
import { confirmOwner } from './biometrics';
import { uuid } from './clock';
import { currentPosition } from './location';
import { add, afterAttempt, discard as discardIn, EMPTY, isOffline, pending, storage, type QueueState } from './queue';

export type PunchResult =
  | { kind: 'done'; receipt: Receipt }
  | { kind: 'saved' }
  | { kind: 'refused'; title: string; message: string; reason: string | null }
  | { kind: 'cancelled' };

type PunchValue = {
  queue: QueueState;
  busy: boolean;
  punch(qr?: string): Promise<PunchResult>;
  sendWaiting(): Promise<{ sent: number; failed: number; waiting: number }>;
  discard(clientId: string): void;
  last: Receipt | null;
};

const PunchContext = createContext<PunchValue | null>(null);

const TITLES: Record<string, string> = {
  outside: 'Fora do local de trabalho',
  mocked: 'Local falso no celular',
  accuracy: 'GPS fraco',
  no_place: 'Local de trabalho sem ponto no mapa',
  qr_invalid: 'QR code não vale',
};

/** Bater o ponto: confirma o dono do celular, lê o GPS, manda; sem internet, guarda e manda depois. */
export function PunchProvider({ children }: { children: ReactNode }) {
  const { api, refresh } = useAuth();
  const [queue, setQueue] = useState<QueueState>(EMPTY);
  const [busy, setBusy] = useState(false);
  const [last, setLast] = useState<Receipt | null>(null);
  const ref = useRef<QueueState>(EMPTY);
  const sending = useRef(false);

  const commit = useCallback((next: QueueState) => {
    ref.current = next;
    setQueue(next);
    storage.write(next);
  }, []);

  const sendWaiting = useCallback(async () => {
    if (sending.current) return { sent: 0, failed: 0, waiting: pending(ref.current).length };
    sending.current = true;
    let sent = 0;
    let failed = 0;
    try {
      for (const item of pending(ref.current)) {
        try {
          const receipt = await api.punch(item.input);
          setLast(receipt);
          commit(afterAttempt(ref.current, item.input.client_id, { ok: true }));
          sent++;
        } catch (e) {
          const offline = isOffline(e);
          commit(afterAttempt(ref.current, item.input.client_id, { ok: false, offline, message: e instanceof ApiError ? e.message : 'Não foi possível enviar.' }));
          if (offline) break;
          failed++;
        }
      }
    } finally {
      sending.current = false;
    }
    if (sent > 0) void refresh();
    return { sent, failed, waiting: pending(ref.current).length };
  }, [api, commit, refresh]);

  useEffect(() => {
    void (async () => {
      commit(await storage.read());
      void sendWaiting();
    })();
    const sub = AppState.addEventListener('change', (state) => {
      if (state === 'active') void sendWaiting();
    });
    return () => sub.remove();
  }, [commit, sendWaiting]);

  const punch = useCallback(
    async (qr?: string): Promise<PunchResult> => {
      setBusy(true);
      try {
        if (!(await confirmOwner())) return { kind: 'cancelled' };
        const pos = await currentPosition();
        const input = {
          latitude: pos?.latitude ?? null,
          longitude: pos?.longitude ?? null,
          accuracy: pos?.accuracy ?? null,
          mocked: pos?.mocked ?? false,
          client_id: uuid(),
          ...(qr ? { qr } : {}),
        };
        const deviceTime = new Date().toISOString();
        try {
          const receipt = await api.punch(input);
          setLast(receipt);
          void refresh();
          void sendWaiting();
          return { kind: 'done', receipt };
        } catch (e) {
          if (isOffline(e)) {
            commit(add(ref.current, { ...input, device_time: deviceTime }));
            return { kind: 'saved' };
          }
          if (e instanceof ApiError) {
            return { kind: 'refused', title: TITLES[e.reason ?? ''] ?? 'Ponto não registrado', message: e.message, reason: e.reason };
          }
          return { kind: 'refused', title: 'Ponto não registrado', message: 'Não foi possível bater o ponto agora. Tente de novo.', reason: null };
        }
      } finally {
        setBusy(false);
      }
    },
    [api, commit, refresh, sendWaiting],
  );

  const value = useMemo<PunchValue>(
    () => ({ queue, busy, punch, sendWaiting, last, discard: (id: string) => commit(discardIn(ref.current, id)) }),
    [queue, busy, punch, sendWaiting, last, commit],
  );
  return <PunchContext.Provider value={value}>{children}</PunchContext.Provider>;
}

export function usePunch(): PunchValue {
  const value = useContext(PunchContext);
  if (!value) throw new Error('usePunch fora do PunchProvider');
  return value;
}
