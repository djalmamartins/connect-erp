import { Inter_400Regular, Inter_500Medium, Inter_600SemiBold, Inter_700Bold, useFonts } from '@expo-google-fonts/inter';
import { router, Stack, type Href } from 'expo-router';
import * as SplashScreen from 'expo-splash-screen';
import { StatusBar } from 'expo-status-bar';
import { useCallback, useEffect, useState } from 'react';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { AuthProvider, useAuth } from '../src/auth/AuthContext';
import { ProfileProvider } from '../src/auth/ProfileContext';
import { pushRoute } from '../src/lib/notifications';
import { loadNotifications } from '../src/lib/notificationsModule';
import { configurePushDisplay } from '../src/lib/push';
import { colors } from '../src/theme';
import { DialogHost } from '../src/ui/Dialog';
import { IntroSplash } from '../src/ui/IntroSplash';
import { Loading } from '../src/ui/kit';
import { LockScreen } from '../src/ui/LockScreen';

configurePushDisplay();

/** Toque no push do chamado abre a conversa (ADR 0641), inclusive com o app fechado. */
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
  if (status === 'loading') {
    return <Loading />;
  }
  if (status === 'locked') {
    return <LockScreen />;
  }
  const signedIn = status === 'signedIn';
  return (
    <Stack
      screenOptions={{ headerShown: false, contentStyle: { backgroundColor: colors.canvas } }}
    >
      <Stack.Protected guard={!signedIn}>
        <Stack.Screen name="login" />
      </Stack.Protected>
      <Stack.Protected guard={signedIn}>
        <Stack.Screen name="(tabs)" />
        <Stack.Screen name="boas-vindas" options={{ gestureEnabled: false, animation: 'fade' }} />
        <Stack.Screen name="termos" options={{ gestureEnabled: false, animation: 'fade' }} />
        <Stack.Screen name="privacidade" />
        <Stack.Screen name="comunicados" />
        <Stack.Screen name="prestacao-de-contas" />
        <Stack.Screen name="encomendas" />
        <Stack.Screen name="visitantes" />
        <Stack.Screen name="documentos" />
        <Stack.Screen name="assembleias/index" />
        <Stack.Screen name="assembleias/[id]" />
        <Stack.Screen name="pets-e-veiculos" />
        <Stack.Screen name="seguranca" />
        <Stack.Screen name="reservar/[id]" />
        <Stack.Screen name="financeiro" />
        <Stack.Screen name="reservas" />
        <Stack.Screen name="ocorrencias" />
        <Stack.Screen name="chamados/index" />
        <Stack.Screen name="chamados/novo" />
        <Stack.Screen name="chamados/[id]" />
        <Stack.Screen name="moradores/index" />
        <Stack.Screen name="moradores/novo" />
        <Stack.Screen name="cnd" />
        <Stack.Screen name="avisos" />
        <Stack.Screen name="visualizar" options={{ presentation: 'fullScreenModal', animation: 'slide_from_bottom' }} />
        <Stack.Screen name="trocar-unidade" options={{ presentation: 'modal' }} />
      </Stack.Protected>
    </Stack>
  );
}

// A tela nativa (símbolo dourado no verde) fica até a abertura animada estar pronta para desenhar.
SplashScreen.preventAutoHideAsync().catch(() => undefined);

export default function RootLayout() {
  const [loaded] = useFonts({ Inter_400Regular, Inter_500Medium, Inter_600SemiBold, Inter_700Bold });
  const [intro, setIntro] = useState(true);
  const hideNative = useCallback(() => {
    SplashScreen.hideAsync().catch(() => undefined);
  }, []);
  const finishIntro = useCallback(() => setIntro(false), []);
  if (!loaded) {
    return null;
  }
  return (
    <SafeAreaProvider>
      <StatusBar style="dark" />
      <AuthProvider>
        <ProfileProvider>
          <RootStack />
        </ProfileProvider>
      </AuthProvider>
      <DialogHost />
      {intro ? (
        <>
          <StatusBar style="light" />
          <IntroSplash onReady={hideNative} onDone={finishIntro} />
        </>
      ) : null}
    </SafeAreaProvider>
  );
}
