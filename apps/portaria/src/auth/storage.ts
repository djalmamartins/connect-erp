import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

/**
 * Tokens do app Portaria no Keychain (iOS) / Keystore (Android); na web (só desenvolvimento), na memória.
 * Dois tokens (ADR 0696): o do aparelho (gdv_, fica até o ERP desligar o tablet) e o do turno do porteiro
 * (gsh_, some ao passar o turno). O PIN nunca é guardado.
 */
const DEVICE_KEY = 'connect.portaria.device';
const SHIFT_KEY = 'connect.portaria.shift';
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
  getDevice: () => read(DEVICE_KEY),
  setDevice: (token: string | null) => write(DEVICE_KEY, token),
  getShift: () => read(SHIFT_KEY),
  setShift: (token: string | null) => write(SHIFT_KEY, token),
};
