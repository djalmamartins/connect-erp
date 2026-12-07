import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

/**
 * Token da sessão do aparelho no Keychain (iOS) / Keystore (Android). Na web (só desenvolvimento) fica na memória.
 * A senha nunca é guardada; só o último e-mail usado, para já vir preenchido.
 */
const TOKEN_KEY = 'connect.meudia.token';
const LOGIN_KEY = 'connect.meudia.last_login';
const PUSH_KEY = 'connect.meudia.push_token';
const REMINDERS_KEY = 'connect.meudia.reminders';
const BIOMETRIC_KEY = 'connect.meudia.biometric';
const NAME_KEY = 'connect.meudia.last_name';
const ARRIVAL_KEY = 'connect.meudia.arrival';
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
  getLastLogin: () => read(LOGIN_KEY),
  setLastLogin: (login: string | null) => write(LOGIN_KEY, login),
  /** Nome de quem está conectado, para o "Olá de novo" da trava (ADR 0794); apagado ao sair. */
  getLastName: () => read(NAME_KEY),
  setLastName: (name: string | null) => write(NAME_KEY, name),
  getPushToken: () => read(PUSH_KEY),
  setPushToken: (token: string | null) => write(PUSH_KEY, token),
  /** Lembretes no aparelho ligados (padrão: sim). */
  async getReminders(): Promise<boolean> {
    return (await read(REMINDERS_KEY)) !== '0';
  },
  setReminders: (on: boolean) => write(REMINDERS_KEY, on ? null : '0'),
  /** Pedir Face ID / digital ao abrir o app (escolha da pessoa, só neste aparelho; ADR 0667). */
  async getBiometric(): Promise<boolean> {
    return (await read(BIOMETRIC_KEY)) === '1';
  },
  setBiometric: (on: boolean) => write(BIOMETRIC_KEY, on ? '1' : null),
  /** Checklist de chegada da visita em andamento (só a última: prédio e dia). */
  getArrival: () => read(ARRIVAL_KEY),
  setArrival: (value: string | null) => write(ARRIVAL_KEY, value),
};
