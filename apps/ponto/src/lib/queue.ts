import { File, Paths } from 'expo-file-system';
import { Platform } from 'react-native';
import { ApiError } from '../api/client';
import type { PunchInput } from '../api/ponto';

/**
 * Marcações feitas sem internet (ADR 0697). O app guarda no celular a posição e a hora do aparelho e manda depois;
 * o servidor aceita até 7 dias e confere o local do mesmo jeito. O client_id evita gravar duas vezes.
 */

export type Waiting = { input: PunchInput; savedAt: string; attempts: number; error: string | null };

export type QueueState = { items: Waiting[] };

export const EMPTY: QueueState = { items: [] };

export const OFFLINE_MAX_DAYS = 7;

export function isOffline(e: unknown): boolean {
  return e instanceof ApiError && (e.code === 'network' || e.code === 'timeout');
}

/** Entra na fila como marcação sem internet, com a hora do celular. Regra pura. */
export function add(state: QueueState, input: PunchInput, now: Date = new Date()): QueueState {
  const item: Waiting = { input: { ...input, offline: true, device_time: input.device_time ?? now.toISOString() }, savedAt: now.toISOString(), attempts: 0, error: null };
  return { items: [...state.items.filter((i) => i.input.client_id !== input.client_id), item] };
}

/** Resultado do envio: enviada sai; sem internet continua; recusada fica com o motivo para a pessoa ver. */
export function afterAttempt(state: QueueState, clientId: string, outcome: { ok: true } | { ok: false; offline: boolean; message: string }): QueueState {
  if (outcome.ok) return { items: state.items.filter((i) => i.input.client_id !== clientId) };
  return {
    items: state.items.map((i) =>
      i.input.client_id === clientId ? { ...i, attempts: i.attempts + 1, error: outcome.offline ? i.error : outcome.message } : i,
    ),
  };
}

/** As que ainda dá para mandar (sem erro do servidor). */
export function pending(state: QueueState): Waiting[] {
  return state.items.filter((i) => i.error === null);
}

export function discard(state: QueueState, clientId: string): QueueState {
  return { items: state.items.filter((i) => i.input.client_id !== clientId) };
}

/** Passou de 7 dias: o servidor não aceita mais; vira pedido de ajuste. Regra pura. */
export function expired(item: Waiting, now: Date = new Date()): boolean {
  return now.getTime() - new Date(item.savedAt).getTime() > OFFLINE_MAX_DAYS * 86400 * 1000;
}

/* ------------------------------------------------------------------ arquivo no celular */

const FILE_NAME = 'ponto-fila.json';

function file(): File | null {
  if (Platform.OS === 'web') return null;
  try {
    return new File(Paths.document, FILE_NAME);
  } catch {
    return null;
  }
}

export const storage = {
  async read(): Promise<QueueState> {
    const f = file();
    if (!f || !f.exists) return EMPTY;
    try {
      const data = JSON.parse(await f.text()) as QueueState;
      return Array.isArray(data?.items) ? data : EMPTY;
    } catch {
      return EMPTY;
    }
  },
  write(state: QueueState): void {
    const f = file();
    if (!f) return;
    try {
      if (!f.exists) f.create();
      f.write(JSON.stringify(state));
    } catch {
      // Sem espaço: continua na memória até o app fechar.
    }
  },
  clear(): void {
    try {
      const f = file();
      if (f?.exists) f.delete();
    } catch {
      // nada a fazer
    }
  },
};
