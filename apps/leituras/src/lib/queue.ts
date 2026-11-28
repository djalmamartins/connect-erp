import { Directory, File, Paths } from 'expo-file-system';
import { Platform } from 'react-native';
import { ApiError } from '../api/client';
import type { Kind, NewReading } from '../api/leituras';
import { meterKey } from './reading';

/**
 * Leituras guardadas no celular até o ERP confirmar (ADR 0695). Toda leitura conferida entra aqui e o app tenta mandar
 * na hora; sem internet (subsolo, casa de máquinas), fica guardada e vai depois. A foto é copiada para a pasta do
 * próprio app. Mandar de novo a mesma leitura corrige no ERP, então repetir um envio não duplica.
 * Também guarda os relógios pulados (sem acesso, quebrado), que ficam só no celular até o fim do mês.
 */

export type QueueItem = {
  key: string;
  input: NewReading;
  photoUri: string | null;
  condominium: { id: number; name: string };
  kind: Kind;
  unitLabel: string;
  meterNumber: string;
  consumption: number;
  /** Fora do normal pela regra da Conferência (vai aparecer na tela Leituras do ERP para olhar). */
  flagged: boolean;
  savedAt: string;
  attempts: number;
  /** Recusada pelo ERP (ex.: mês fechado, leitura menor que a anterior): precisa de alguém corrigir. */
  error: string | null;
};

export type Skip = { key: string; condominiumId: number; reason: string; at: string };

export type QueueState = { userId: number | null; items: QueueItem[]; skips: Skip[] };

export const EMPTY: QueueState = { userId: null, items: [], skips: [] };

/** Entra ou troca (mesmo relógio e mês = correção), e tira o "pulado" do relógio. Regra pura. */
export function put(state: QueueState, item: QueueItem): QueueState {
  return {
    ...state,
    items: [...state.items.filter((i) => i.key !== item.key), item],
    skips: state.skips.filter((s) => s.key !== item.key),
  };
}

export function remove(state: QueueState, key: string): QueueState {
  return { ...state, items: state.items.filter((i) => i.key !== key) };
}

export function skip(state: QueueState, entry: Skip): QueueState {
  return { ...state, skips: [...state.skips.filter((s) => s.key !== entry.key), entry] };
}

export function unskip(state: QueueState, key: string): QueueState {
  return { ...state, skips: state.skips.filter((s) => s.key !== key) };
}

/** Pulados de meses anteriores não valem mais. Regra pura. */
export function dropOldSkips(state: QueueState, competence: string): QueueState {
  return { ...state, skips: state.skips.filter((s) => s.key.endsWith(`:${competence}`)) };
}

/** Falta de conexão: a leitura espera. Outro erro do servidor: a leitura fica marcada para corrigir. */
export function isOffline(e: unknown): boolean {
  return e instanceof ApiError && (e.code === 'network' || e.code === 'timeout');
}

/** Resultado de uma tentativa de envio. Regra pura. */
export function afterAttempt(state: QueueState, key: string, outcome: { ok: true } | { ok: false; offline: boolean; message: string }): QueueState {
  if (outcome.ok) return remove(state, key);
  return {
    ...state,
    items: state.items.map((i) =>
      i.key === key ? { ...i, attempts: i.attempts + 1, error: outcome.offline ? i.error : outcome.message } : i,
    ),
  };
}

export function itemKey(input: NewReading): string {
  return meterKey(input.meter_id, input.competence);
}

/* ------------------------------------------------------------------ arquivo no celular */

const FILE_NAME = 'leituras-fila.json';
const PHOTO_DIR = 'leituras-fotos';

function file(): File | null {
  if (Platform.OS === 'web') return null;
  try {
    return new File(Paths.document, FILE_NAME);
  } catch {
    return null;
  }
}

function photoDir(): Directory | null {
  if (Platform.OS === 'web') return null;
  try {
    const dir = new Directory(Paths.document, PHOTO_DIR);
    if (!dir.exists) dir.create();
    return dir;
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
      return Array.isArray(data?.items) && Array.isArray(data?.skips) ? data : EMPTY;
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
      // Sem espaço: a leitura continua na memória até o app fechar.
    }
  },
  /** Copia a foto da câmera (pasta temporária) para a pasta do app. Devolve o novo endereço. */
  keepPhoto(uri: string, key: string): string {
    const dir = photoDir();
    if (!dir) return uri;
    try {
      const target = new File(dir, `${key.replace(/\W/g, '-')}-${Date.now()}.jpg`);
      new File(uri).copy(target);
      return target.uri;
    } catch {
      return uri;
    }
  },
  dropPhoto(uri: string | null): void {
    if (!uri || !uri.includes(PHOTO_DIR)) return;
    try {
      const f = new File(uri);
      if (f.exists) f.delete();
    } catch {
      // nada a fazer
    }
  },
  /** Ao sair da conta: apaga a fila e as fotos guardadas. */
  clear(): void {
    try {
      const f = file();
      if (f?.exists) f.delete();
      const dir = photoDir();
      if (dir?.exists) dir.delete();
    } catch {
      // nada a fazer
    }
  },
};
