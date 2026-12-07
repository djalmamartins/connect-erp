import { Inter_400Regular, Inter_500Medium, Inter_600SemiBold, Inter_700Bold, useFonts } from '@expo-google-fonts/inter';
import { router, Stack, type Href } from 'expo-router';
import * as SplashScreen from 'expo-splash-screen';
import { StatusBar } from 'expo-status-bar';
import { useCallback, useEffect, useState } from 'react';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { AuthProvider, useAuth } from '../src/auth/AuthContext';
import { loadNotifications } from '../src/lib/notificationsModule';
import { configurePushDisplay } from '../src/lib/push';
import { SacOutbox } from '../src/lib/sacOffline';
import { pushRoute } from '../src/lib/tickets';
import { colors } from '../src/theme';
import { DialogHost } from '../src/ui/Dialog';
import { IntroSplash } from '../src/ui/IntroSplash';
import { LockScreen } from '../src/ui/LockScreen';
import { Loading } from '../src/ui/kit';

configurePushDisplay();

/** Toque no push abre o chamado, inclusive com o app fechado. */
function usePushNavigation(signedIn: boolean) {
  useEffect(() => {
    const Notifications = loadNotifications();
    if (!signedIn || !Notifications) return;
    const open = (data: unknown) => {
      const route = pushRoute(data);
      if (route) router.push(route as Href);
    };
    const last = Notifications.getLastNotificationResponse();
    if (last) {
      open(last.notification.request.content.data);
      Notifications.clearLastNotificationResponse();
    }
    const sub = Notifications.addNotificationResponseReceivedListener((response) => open(response.notification.request.content.data));
    return () => sub.remove();
  }, [signedIn]);
}

function RootStack() {
  const { status } = useAuth();
  usePushNavigation(status === 'signedIn');
  if (status === 'loading') return <Loading />;
  if (status === 'locked') return <LockScreen />;
  const signedIn = status === 'signedIn';
  return (
    <SacOutbox>
    <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: colors.canvas } }}>
      <Stack.Protected guard={!signedIn}>
        <Stack.Screen name="login" />
      </Stack.Protected>
      <Stack.Protected guard={signedIn}>
        <Stack.Screen name="(tabs)" />
        <Stack.Screen name="chamados/[id]" />
      </Stack.Protected>
    </Stack>
    </SacOutbox>
  );
}

// A tela nativa (marca dourada no cinza) fica até a abertura animada estar pronta para desenhar.
SplashScreen.preventAutoHideAsync().catch(() => undefined);

export default function RootLayout() {
  const [loaded] = useFonts({ Inter_400Regular, Inter_500Medium, Inter_600SemiBold, Inter_700Bold });
  const [intro, setIntro] = useState(true);
  const hideNative = useCallback(() => {
    SplashScreen.hideAsync().catch(() => undefined);
  }, []);
  const finishIntro = useCallback(() => setIntro(false), []);
  if (!loaded) return null;
  return (
    <SafeAreaProvider>
      <StatusBar style="dark" />
      <AuthProvider>
        <RootStack />
      </AuthProvider>
      <DialogHost />
      {intro ? <IntroSplash onReady={hideNative} onDone={finishIntro} /> : null}
    </SafeAreaProvider>
  );
}
