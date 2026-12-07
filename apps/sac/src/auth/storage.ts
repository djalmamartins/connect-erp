import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

/** Token da sessão do aparelho no Keychain (iOS) / Keystore (Android). Na web (só desenvolvimento) fica na memória. */
const TOKEN_KEY = 'connect.sac.token';
const LOGIN_KEY = 'connect.sac.last_login';
const PUSH_KEY = 'connect.sac.push_token';
const QUEUE_CONDOMINIUM_KEY = 'connect.sac.queue_condominium';
const BIOMETRIC_KEY = 'connect.sac.biometric';
const RECENT_KEY = 'connect.sac.recent_searches';
const memory = new Map<string, string>();

async function read(key: string): Promise<string | null> {
  if (Platform.OS === 'web') return memory.get(key) ?? null;
  return SecureStore.getItemAsync(key);
}

async function write(key: string, value: string | null): Promise<void> {
  if (Platform.OS === 'web') {
    if (value === null) memory.delete(key);
    else memory.set(key, value);
    return;
  }
  if (value === null) await SecureStore.deleteItemAsync(key);
  else await SecureStore.setItemAsync(key, value);
}

export const storage = {
  getToken: () => read(TOKEN_KEY),
  setToken: (token: string | null) => write(TOKEN_KEY, token),
  /** Último e-mail ou CPF, para vir preenchido. A senha nunca é guardada. */
  getLastLogin: () => read(LOGIN_KEY),
  setLastLogin: (login: string | null) => write(LOGIN_KEY, login),
  getPushToken: () => read(PUSH_KEY),
  setPushToken: (token: string | null) => write(PUSH_KEY, token),
  /** Condomínio escolhido no filtro da Fila (ADR 0670); 0 ou vazio = todos. */
  getQueueCondominium: () => read(QUEUE_CONDOMINIUM_KEY),
  setQueueCondominium: (id: number) => write(QUEUE_CONDOMINIUM_KEY, id > 0 ? String(id) : null),
  /** Pedir Face ID / digital ao abrir o app (escolha da pessoa, só neste aparelho; ADR 0796, igual ao Leituras). */
  async getBiometric(): Promise<boolean> {
    return (await read(BIOMETRIC_KEY)) === '1';
  },
  setBiometric: (on: boolean) => write(BIOMETRIC_KEY, on ? '1' : null),
  /** Últimas buscas da aba Buscar, mais nova primeiro (ADR 0796). */
  async getRecentSearches(): Promise<string[]> {
    try {
      const list = JSON.parse((await read(RECENT_KEY)) ?? '[]');
      return Array.isArray(list) ? list.filter((v): v is string => typeof v === 'string') : [];
    } catch {
      return [];
    }
  },
  setRecentSearches: (list: string[]) => write(RECENT_KEY, list.length > 0 ? JSON.stringify(list) : null),
};
