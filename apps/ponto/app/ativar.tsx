import { StatusBar } from 'expo-status-bar';
import { useState } from 'react';
import { Image, KeyboardAvoidingView, Platform, ScrollView, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { ApiError } from '../src/api/client';
import { useAuth } from '../src/auth/AuthContext';
import { colors, fonts, radius, space } from '../src/theme';
import { Body, Button, Field } from '../src/ui/kit';

/** Ativar o celular (ADR 0697): CPF e o código de 6 números que o gestor gerou no ERP. Vale uma vez, por 24 horas. */
export default function Ativar() {
  const { activate } = useAuth();
  const [cpf, setCpf] = useState('');
  const [code, setCode] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function submit() {
    setError(null);
    const digits = cpf.replace(/\D/g, '');
    const codeDigits = code.replace(/\D/g, '');
    if (digits.length !== 11) {
      setError('Digite o seu CPF com 11 números.');
      return;
    }
    if (codeDigits.length !== 6) {
      setError('Digite o código de 6 números que o gestor passou.');
      return;
    }
    setBusy(true);
    try {
      await activate(digits, codeDigits);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Não foi possível ativar agora.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <SafeAreaView style={styles.page}>
      <StatusBar style="dark" />
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <ScrollView contentContainerStyle={styles.scroll} keyboardShouldPersistTaps="handled">
          <Image source={require('../assets/icon.png')} style={styles.icon} accessibilityLabel="Connect Ponto" />
          <Text style={styles.brand}>Ponto</Text>
          <View style={styles.card}>
            <Text style={styles.eyebrow}>Connect Ponto</Text>
            <Text style={styles.title}>Ativar este celular</Text>
            <Body muted>Peça ao gestor o código de ativação. Ele vale por 24 horas e uma vez só.</Body>
            <Field label="CPF" value={cpf} onChangeText={setCpf} mask="cpf" autoComplete="off" />
            <Field
              label="Código de ativação"
              value={code}
              onChangeText={(t) => setCode(t.replace(/\D/g, '').slice(0, 6))}
              keyboardType="number-pad"
              maxLength={6}
              autoComplete="one-time-code"
              textContentType="oneTimeCode"
              onSubmitEditing={submit}
            />
            {error ? (
              <Text style={styles.error} accessibilityLiveRegion="polite">
                {error}
              </Text>
            ) : null}
            <Button title="Ativar" onPress={submit} busy={busy} />
            <Body muted style={styles.note}>
              Cada pessoa bate ponto em um celular só. Ativar aqui desliga o celular usado antes. O ponto só vale no local de trabalho.
            </Body>
          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: colors.accentSoft },
  scroll: { flexGrow: 1, justifyContent: 'center', padding: space[5], gap: space[6] },
  icon: { width: 112, height: 112, borderRadius: 26, alignSelf: 'center' },
  brand: { fontFamily: fonts.bold, fontSize: 28, color: colors.text, textAlign: 'center', marginTop: -space[3] },
  card: { backgroundColor: colors.surface, borderRadius: radius.lg, padding: space[5], gap: space[4] },
  eyebrow: { fontFamily: fonts.semibold, fontSize: 12, letterSpacing: 0.6, textTransform: 'uppercase', color: colors.accent },
  title: { fontFamily: fonts.bold, fontSize: 20, color: colors.text, marginTop: -space[2] },
  error: { fontFamily: fonts.medium, fontSize: 14, color: colors.danger },
  note: { fontSize: 13, lineHeight: 19 },
});
