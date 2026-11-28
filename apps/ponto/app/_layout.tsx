import { Inter_400Regular, Inter_500Medium, Inter_600SemiBold, Inter_700Bold, useFonts } from '@expo-google-fonts/inter';
import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { AuthProvider, useAuth } from '../src/auth/AuthContext';
import { PunchProvider } from '../src/lib/PunchContext';
import { colors } from '../src/theme';
import { DialogHost } from '../src/ui/Dialog';
import { Loading } from '../src/ui/kit';

function RootStack() {
  const { status } = useAuth();
  if (status === 'loading') return <Loading />;
  const signedIn = status === 'signedIn';
  const stack = (
    <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: colors.canvas } }}>
      <Stack.Protected guard={!signedIn}>
        <Stack.Screen name="ativar" />
      </Stack.Protected>
      <Stack.Protected guard={signedIn}>
        <Stack.Screen name="(tabs)" />
        <Stack.Screen name="qr" options={{ presentation: 'fullScreenModal', contentStyle: { backgroundColor: '#0e0b14' } }} />
        <Stack.Screen name="comprovante" options={{ presentation: 'modal' }} />
        <Stack.Screen name="ajuste" options={{ presentation: 'modal' }} />
      </Stack.Protected>
    </Stack>
  );
  return signedIn ? <PunchProvider>{stack}</PunchProvider> : stack;
}

export default function RootLayout() {
  const [loaded] = useFonts({ Inter_400Regular, Inter_500Medium, Inter_600SemiBold, Inter_700Bold });
  if (!loaded) return null;
  return (
    <SafeAreaProvider>
      <StatusBar style="dark" />
      <AuthProvider>
        <RootStack />
      </AuthProvider>
      <DialogHost />
    </SafeAreaProvider>
  );
}
