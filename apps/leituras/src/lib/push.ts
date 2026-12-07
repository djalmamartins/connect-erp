import Constants from 'expo-constants';
import { Platform } from 'react-native';
import type { LeiturasApi } from '../api/leituras';
import { storage } from '../auth/storage';
import { loadNotifications } from './notificationsModule';

/**
 * Push do Leituras (ADR 0793): o aviso "Hoje é dia de leitura" do dia 28 (ou da sexta antes, quando cai no fim de
 * semana), mandado pelo ERP. Sem o projectId do EAS (app.json › extra.eas.projectId), na web ou no Expo Go do Android
 * não faz nada; o app funciona igual.
 */
export function pushProjectId(): string | null {
  const id = (Constants.expoConfig?.extra as { eas?: { projectId?: string } } | undefined)?.eas?.projectId ?? Constants.easConfig?.projectId;
  return typeof id === 'string' && id !== '' ? id : null;
}

export function configurePushDisplay(): void {
  const Notifications = loadNotifications();
  if (!Notifications) return;
  Notifications.setNotificationHandler({
    handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: true, shouldSetBadge: false }),
  });
}

export async function registerPush(api: LeiturasApi): Promise<string | null> {
  const projectId = pushProjectId();
  const Notifications = loadNotifications();
  if (!Notifications || !projectId) return null;
  try {
    if (Platform.OS === 'android') {
      await Notifications.setNotificationChannelAsync('leituras', { name: 'Dia de leitura', importance: Notifications.AndroidImportance.HIGH });
    }
    let { status } = await Notifications.getPermissionsAsync();
    if (status !== 'granted') status = (await Notifications.requestPermissionsAsync()).status;
    if (status !== 'granted') return null;
    const token = (await Notifications.getExpoPushTokenAsync({ projectId })).data;
    await api.registerPush(token, Platform.OS);
    await storage.setPushToken(token);
    return token;
  } catch {
    return null;
  }
}

export async function forgetPush(api: LeiturasApi): Promise<void> {
  const token = await storage.getPushToken();
  if (!token) return;
  try {
    await api.forgetPush(token);
  } catch {
    // Sem rede: o servidor apaga quando o Expo disser que o aparelho saiu.
  }
  await storage.setPushToken(null);
}
