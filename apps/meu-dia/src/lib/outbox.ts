import { Directory, File, Paths } from 'expo-file-system';
import { Platform } from 'react-native';
import { ApiError, type UploadFile } from '../api/client';

/**
 * Caixa de saída dos apps da equipe sem internet (ADR 0791). O que a pessoa manda sem sinal (chamado, resposta,
 * tarefa feita, foto da vistoria) fica num arquivo dentro do app, com as fotos copiadas para a pasta do próprio app,
 * e vai sozinho quando o sinal volta (useAutoSend). Cada envio tem um id (UUID) que vai no cabeçalho Idempotency-Key:
 * se o sinal cai no meio e o app manda de novo, o ERP devolve a primeira resposta sem gravar outra vez.
 * Vai na ordem em que foi guardado. Recusado pelo ERP (validação, sem permissão) fica com o motivo para a pessoa ver.
 * Este arquivo é igual nos apps da equipe: copiar sem mudar.
 */

export type OutboxItem = {
  id: string;
  kind: string;
  /** O que aparece para a pessoa: "Resposta no chamado SAC-20261206-0003". */
  label: string;
  /** Agrupa por tela (ex.: o chamado 12), para mostrar o que está guardado ali. */
  ref: string | null;
  payload: Record<string, unknown>;
  files: UploadFile[];
  savedAt: string;
  attempts: number;
  error: string | null;
};

export type OutboxState = { userId: number | null; items: OutboxItem[] };

export const EMPTY_OUTBOX: OutboxState = { userId: null, items: [] };

/**
 * Sem rede, sem resposta, ERP fora do ar (5xx), ainda gravando a primeira tentativa ou sessão vencida (401, a pessoa
 * entra de novo e o envio continua): espera e tenta de novo. O resto é recusa do ERP e fica com o motivo.
 */
export function isWaitingError(e: unknown): boolean {
  return e instanceof ApiError && (e.code === 'network' || e.code === 'timeout' || e.code === 'in_progress' || e.status >= 500 || e.status === 0 || e.status === 401);
}

export function uuid(random: () => number = Math.random): string {
  const hex = '0123456789abcdef';
  let out = '';
  for (let i = 0; i < 36; i++) {
    if (i === 8 || i === 13 || i === 18 || i === 23) out += '-';
    else if (i === 14) out += '4';
    else if (i === 19) out += hex[(Math.floor(random() * 16) & 0x3) | 0x8];
    else out += hex[Math.floor(random() * 16)];
  }
  return out;
}

/** Regras puras da caixa de saída. */
export function enqueue(state: OutboxState, item: Omit<OutboxItem, 'attempts' | 'error' | 'savedAt'> & { savedAt?: string }, now: Date = new Date()): OutboxState {
  const full: OutboxItem = { ...item, savedAt: item.savedAt ?? now.toISOString(), attempts: 0, error: null };
  return { ...state, items: [...state.items.filter((i) => i.id !== item.id), full] };
}

export function settle(state: OutboxState, id: string, outcome: { ok: true } | { ok: false; waiting: boolean; message: string }): OutboxState {
  if (outcome.ok) return { ...state, items: state.items.filter((i) => i.id !== id) };
  return {
    ...state,
    items: state.items.map((i) => (i.id === id ? { ...i, attempts: i.attempts + 1, error: outcome.waiting ? i.error : outcome.message } : i)),
  };
}

export function drop(state: OutboxState, id: string): OutboxState {
  return { ...state, items: state.items.filter((i) => i.id !== id) };
}

/** Pede para tentar de novo um envio recusado (depois de a pessoa resolver o motivo). */
export function retry(state: OutboxState, id: string): OutboxState {
  return { ...state, items: state.items.map((i) => (i.id === id ? { ...i, error: null } : i)) };
}

/** O que ainda vai sozinho, na ordem em que foi guardado. */
export function sendableItems(state: OutboxState): OutboxItem[] {
  return state.items.filter((i) => i.error === null);
}

export function normalizeOutbox(data: unknown): OutboxState {
  const d = data as Partial<OutboxState> | null;
  if (!d || !Array.isArray(d.items)) return EMPTY_OUTBOX;
  return { userId: typeof d.userId === 'number' ? d.userId : null, items: d.items.filter((i) => typeof i?.id === 'string' && typeof i?.kind === 'string') };
}

/* ------------------------------------------------------------------ arquivo no celular */

export function outboxStorage(fileName: string, photoDirName: string) {
  function file(): File | null {
    if (Platform.OS === 'web') return null;
    try {
      return new File(Paths.document, fileName);
    } catch {
      return null;
    }
  }
  function photoDir(): Directory | null {
    if (Platform.OS === 'web') return null;
    try {
      const dir = new Directory(Paths.document, photoDirName);
      if (!dir.exists) dir.create();
      return dir;
    } catch {
      return null;
    }
  }
  return {
    async read(): Promise<OutboxState> {
      const f = file();
      if (!f || !f.exists) return EMPTY_OUTBOX;
      try {
        return normalizeOutbox(JSON.parse(await f.text()));
      } catch {
        return EMPTY_OUTBOX;
      }
    },
    write(state: OutboxState): void {
      const f = file();
      if (!f) return;
      try {
        if (!f.exists) f.create();
        f.write(JSON.stringify(state));
      } catch {
        // Sem espaço: continua na memória até o app fechar.
      }
    },
    /** Copia as fotos (a câmera grava numa pasta temporária que o sistema limpa) para a pasta do app. */
    keepFiles(id: string, files: UploadFile[]): UploadFile[] {
      const dir = photoDir();
      if (!dir) return files;
      return files.map((f, n) => {
        try {
          const target = new File(dir, `${id}-${n}-${f.name.replace(/[^\w.-]/g, '-')}`);
          new File(f.uri).copy(target);
          return { ...f, uri: target.uri };
        } catch {
          return f;
        }
      });
    },
    dropFiles(files: UploadFile[]): void {
      for (const f of files) {
        if (!f.uri.includes(photoDirName)) continue;
        try {
          const file = new File(f.uri);
          if (file.exists) file.delete();
        } catch {
          // nada a fazer
        }
      }
    },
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
}
