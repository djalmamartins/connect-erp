import { Inter_400Regular, Inter_500Medium, Inter_600SemiBold, Inter_700Bold, useFonts } from '@expo-google-fonts/inter';
import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { AuthProvider, useAuth } from '../src/auth/AuthContext';
import { colors } from '../src/theme';
import { DialogHost } from '../src/ui/Dialog';
import { Loading } from '../src/ui/kit';

function RootStack() {
  const { status } = useAuth();
  if (status === 'loading') return <Loading />;
  return (
    <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: colors.canvas } }}>
      <Stack.Protected guard={status === 'needsDevice'}>
        <Stack.Screen name="ativar" />
      </Stack.Protected>
      <Stack.Protected guard={status === 'needsShift'}>
        <Stack.Screen name="entrar" />
      </Stack.Protected>
      <Stack.Protected guard={status === 'onShift'}>
        <Stack.Screen name="(tabs)" />
        <Stack.Screen name="buscar" options={{ presentation: 'modal' }} />
        <Stack.Screen name="unidade/[id]" />
        <Stack.Screen name="ocorrencia" options={{ presentation: 'modal' }} />
        <Stack.Screen name="achados" />
      </Stack.Protected>
    </Stack>
  );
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
