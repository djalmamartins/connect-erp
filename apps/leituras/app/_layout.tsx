import { Inter_400Regular, Inter_500Medium, Inter_600SemiBold, Inter_700Bold, useFonts } from '@expo-google-fonts/inter';
import { Stack } from 'expo-router';
import * as SplashScreen from 'expo-splash-screen';
import { StatusBar } from 'expo-status-bar';
import { useCallback, useState } from 'react';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { AuthProvider, useAuth } from '../src/auth/AuthContext';
import { configurePushDisplay } from '../src/lib/push';
import { WorkProvider } from '../src/lib/WorkContext';
import { colors } from '../src/theme';
import { DialogHost } from '../src/ui/Dialog';
import { IntroSplash } from '../src/ui/IntroSplash';
import { INTRO } from '../src/ui/introConfig';
import { Loading } from '../src/ui/kit';
import { LockScreen } from '../src/ui/LockScreen';

function RootStack() {
  const { status } = useAuth();
  if (status === 'loading') return <Loading />;
  if (status === 'locked') return <LockScreen />;
  const signedIn = status === 'signedIn';
  const stack = (
    <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: colors.canvas } }}>
      <Stack.Protected guard={!signedIn}>
        <Stack.Screen name="login" />
      </Stack.Protected>
      <Stack.Protected guard={signedIn}>
        <Stack.Screen name="(tabs)" />
        <Stack.Screen name="leitura/[meterId]" options={{ presentation: 'fullScreenModal', contentStyle: { backgroundColor: '#0e1412' } }} />
        <Stack.Screen name="enviado" options={{ presentation: 'modal' }} />
        <Stack.Screen name="escolher" options={{ presentation: 'modal' }} />
      </Stack.Protected>
    </Stack>
  );
  return signedIn ? <WorkProvider>{stack}</WorkProvider> : stack;
}

// A tela nativa (a marca da Connect no fundo do app) fica até a abertura animada estar pronta (ADR 0705).
SplashScreen.preventAutoHideAsync().catch(() => undefined);
configurePushDisplay();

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
      <StatusBar style={intro ? INTRO.statusBar : 'dark'} />
      <AuthProvider>
        <RootStack />
      </AuthProvider>
      <DialogHost />
      {intro ? <IntroSplash onReady={hideNative} onDone={finishIntro} /> : null}
    </SafeAreaProvider>
  );
}
