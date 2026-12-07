import { File, Paths } from 'expo-file-system';
import { Platform } from 'react-native';
import { ApiError } from '../api/client';

/**
 * Cópia sem internet (ADR 0790), o mesmo jeito do dia sem internet do Meu Dia (ADR 0669) para qualquer resposta de
 * GET: a última resposta de cada chave fica num arquivo dentro do app (pasta de documentos do próprio app), só da
 * pessoa conectada e só das MAX chaves vistas por último. Sem conexão, a tela mostra a cópia com a hora em que foi
 * salva. O arquivo é apagado ao sair da conta. Este arquivo é igual nos apps da equipe: copiar sem mudar.
 */

/** Só falta de conexão (sem rede ou sem resposta) usa a cópia; erro do servidor continua aparecendo como erro. */
export function isOfflineError(e: unknown): boolean {
  return e instanceof ApiError && (e.code === 'network' || e.code === 'timeout');
}

export type CopyEntry<T> = { savedAt: string; data: T };
export type CopyFile = { userId: number; entries: Record<string, CopyEntry<unknown>> };

/** Guarda (ou troca) uma chave e mantém só as `max` mais recentes. Outra pessoa conectada começa do zero. Regra pura. */
export function putCopy(current: CopyFile | null, userId: number, key: string, data: unknown, now: Date, max: number): CopyFile {
  const base: CopyFile = current && current.userId === userId ? current : { userId, entries: {} };
  const entries = { ...base.entries, [key]: { savedAt: now.toISOString(), data } };
  const keep = Object.entries(entries)
    .sort((a, b) => b[1].savedAt.localeCompare(a[1].savedAt))
    .slice(0, max);
  return { userId, entries: Object.fromEntries(keep) };
}

export function getCopy<T>(current: CopyFile | null, userId: number, key: string): CopyEntry<T> | null {
  if (!current || current.userId !== userId) return null;
  return (current.entries[key] as CopyEntry<T> | undefined) ?? null;
}

/** "de hoje às 14:32", "de ontem às 18:05" ou "de 25/11 às 09:10". */
export function savedLabel(savedAt: string, now: Date): string {
  const at = new Date(savedAt);
  const hhmm = `${String(at.getHours()).padStart(2, '0')}:${String(at.getMinutes()).padStart(2, '0')}`;
  const day = (d: Date) => `${d.getFullYear()}-${d.getMonth()}-${d.getDate()}`;
  const yesterday = new Date(now);
  yesterday.setDate(now.getDate() - 1);
  if (day(at) === day(now)) return `de hoje às ${hhmm}`;
  if (day(at) === day(yesterday)) return `de ontem às ${hhmm}`;
  return `de ${String(at.getDate()).padStart(2, '0')}/${String(at.getMonth() + 1).padStart(2, '0')} às ${hhmm}`;
}

/**
 * Um arquivo de cópias. As gravações passam uma de cada vez (fila de promessas), para duas telas salvando juntas não
 * apagarem a cópia uma da outra.
 */
export function offlineCopy(fileName: string, max: number) {
  let chain: Promise<unknown> = Promise.resolve();

  function file(): File | null {
    if (Platform.OS === 'web') return null;
    try {
      return new File(Paths.document, fileName);
    } catch {
      return null;
    }
  }

  async function read(): Promise<CopyFile | null> {
    const f = file();
    if (!f || !f.exists) return null;
    try {
      const data = JSON.parse(await f.text()) as CopyFile;
      return typeof data?.userId === 'number' && data.entries && typeof data.entries === 'object' ? data : null;
    } catch {
      return null;
    }
  }

  return {
    save(userId: number, key: string, data: unknown): Promise<void> {
      const next = chain.then(async () => {
        const f = file();
        if (!f) return;
        try {
          const updated = putCopy(await read(), userId, key, data, new Date(), max);
          if (!f.exists) f.create();
          f.write(JSON.stringify(updated));
        } catch {
          // Sem espaço ou sem acesso: o app segue normal, só não terá a cópia sem internet.
        }
      });
      chain = next.catch(() => undefined);
      return next;
    },
    async load<T>(userId: number, key: string): Promise<CopyEntry<T> | null> {
      await chain;
      return getCopy<T>(await read(), userId, key);
    },
    clear(): void {
      const f = file();
      try {
        if (f?.exists) f.delete();
      } catch {
        // nada a fazer
      }
    },
  };
}

/**
 * Busca do servidor e guarda a cópia; sem conexão, devolve a cópia (com a hora) ou repassa o erro se não houver.
 * `stale` = hora da cópia mostrada, ou null quando veio do servidor agora.
 */
export async function freshOrCopy<T>(
  store: ReturnType<typeof offlineCopy>,
  userId: number | null,
  key: string,
  fetcher: () => Promise<T>,
): Promise<{ data: T; stale: string | null }> {
  try {
    const data = await fetcher();
    if (userId !== null) void store.save(userId, key, data);
    return { data, stale: null };
  } catch (e) {
    if (userId !== null && isOfflineError(e)) {
      const saved = await store.load<T>(userId, key);
      if (saved) return { data: saved.data, stale: saved.savedAt };
    }
    throw e;
  }
}
