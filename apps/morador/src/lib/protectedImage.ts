import { File, Paths } from 'expo-file-system';
import { useEffect, useState } from 'react';
import { type ImageURISource, Platform } from 'react-native';

/**
 * Foto protegida pelo login do app (foto do perfil, fotos da vistoria), ADR 0775.
 *
 * No iPhone o <Image> manda o cabeçalho "Authorization" junto do endereço, mas no Android (Expo Go) a imagem
 * sai sem ele: o servidor responde 401 e o app ficava com as iniciais ou o quadrado vazio, embora a foto
 * tivesse sido salva. Aqui o app baixa a foto com o token (como já faz com o boleto em PDF), guarda no cache
 * do aparelho e o <Image> abre o arquivo local, igual nos dois celulares. Sem cabeçalho, nada muda.
 */
export type ProtectedSource = { uri: string; headers?: Record<string, string> };

const loaded = new Map<string, Promise<string>>();

/** Nome do arquivo no cache para um endereço (regra pura): o mesmo endereço cai sempre no mesmo arquivo. */
export function cacheFileName(uri: string): string {
  let a = 5381;
  let b = 52711;
  for (let i = 0; i < uri.length; i++) {
    const c = uri.charCodeAt(i);
    a = (Math.imul(a, 33) ^ c) >>> 0;
    b = (Math.imul(b, 31) + c) >>> 0;
  }
  return `foto-${a.toString(16).padStart(8, '0')}${b.toString(16).padStart(8, '0')}.img`;
}

/** Precisa baixar antes de mostrar? Só quando o endereço é da internet e leva o cabeçalho do login. */
export function needsDownload(source: ProtectedSource | null | undefined): boolean {
  if (!source?.uri || !/^https?:\/\//i.test(source.uri)) return false;
  return Object.keys(source.headers ?? {}).some((name) => name.toLowerCase() === 'authorization');
}

async function download(source: ProtectedSource): Promise<string> {
  if (Platform.OS === 'web') {
    const response = await fetch(source.uri, { headers: source.headers });
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
    return URL.createObjectURL(await response.blob());
  }
  const file = await File.downloadFileAsync(source.uri, new File(Paths.cache, cacheFileName(source.uri)), {
    headers: source.headers,
    idempotent: true,
  });
  return file.uri;
}

/** Endereço local da foto, baixada uma vez por endereço enquanto o app está aberto. Falha = rejeita e tenta de novo depois. */
export function loadProtectedImage(source: ProtectedSource): Promise<string> {
  const key = source.uri;
  let pending = loaded.get(key);
  if (!pending) {
    pending = download(source);
    loaded.set(key, pending);
    pending.catch(() => loaded.delete(key));
  }
  return pending;
}

/**
 * Para o <Image>: devolve a fonte pronta (arquivo local quando a foto é protegida), null enquanto baixa e
 * failed = true se o servidor recusar ou a rede cair.
 */
export function useProtectedImage(source: ProtectedSource | null | undefined): { source: ImageURISource | null; failed: boolean } {
  const uri = source?.uri ?? '';
  const auth = Object.entries(source?.headers ?? {}).find(([name]) => name.toLowerCase() === 'authorization')?.[1] ?? '';
  const direct = !needsDownload(source);
  const [state, setState] = useState<{ key: string; local: string | null; failed: boolean }>({ key: '', local: null, failed: false });

  useEffect(() => {
    if (direct || !source) return;
    let alive = true;
    loadProtectedImage(source).then(
      (local) => alive && setState({ key: uri, local, failed: false }),
      () => alive && setState({ key: uri, local: null, failed: true }),
    );
    return () => {
      alive = false;
    };
    // O endereço e o token decidem a foto; o objeto source muda a cada render.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [uri, auth, direct]);

  if (direct) return { source: uri ? { uri } : null, failed: false };
  if (state.key !== uri) return { source: null, failed: false };
  return { source: state.local ? { uri: state.local } : null, failed: state.failed };
}
