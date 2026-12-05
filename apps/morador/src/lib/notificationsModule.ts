import Constants, { ExecutionEnvironment } from 'expo-constants';
import { Platform } from 'react-native';
import type * as NotificationsModule from 'expo-notifications';

/**
 * expo-notifications carregado só quando o aparelho tem o módulo nativo (ADR 0762).
 * O Expo Go do Android não traz o push desde o SDK 53: importar o pacote ali para o app com a tela vermelha
 * "Cannot find native module 'ExpoApplication'". Por isso ninguém importa 'expo-notifications' direto
 * (tools/apps-notificacoes.php confere): sem o módulo, o app abre normal e os avisos ficam no sininho.
 * No iPhone (Expo Go ou app instalado) e no Android com o app instalado, tudo funciona como antes.
 * Este arquivo é igual nos apps que usam notificação.
 */
export type Notifications = typeof NotificationsModule;

let cached: Notifications | null | undefined;

/** true onde o pacote não pode ser carregado: web e Expo Go no Android. */
export function notificationsUnavailable(): boolean {
  if (Platform.OS === 'web') return true;
  return Platform.OS === 'android' && Constants.executionEnvironment === ExecutionEnvironment.StoreClient;
}

/** O módulo de notificações, ou null onde ele não existe. */
export function loadNotifications(): Notifications | null {
  if (cached !== undefined) return cached;
  if (notificationsUnavailable()) {
    cached = null;
    return cached;
  }
  try {
    // eslint-disable-next-line @typescript-eslint/no-require-imports
    cached = require('expo-notifications') as Notifications;
  } catch {
    cached = null;
  }
  return cached;
}
