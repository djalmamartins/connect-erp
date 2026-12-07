import Ionicons from '@expo/vector-icons/Ionicons';
import { StatusBar } from 'expo-status-bar';
import { useRef, useState } from 'react';
import { Image, KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, View, type TextInputInstance } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { ApiError } from '../src/api/client';
import { useAuth } from '../src/auth/AuthContext';
import { colors, fonts, space } from '../src/theme';
import { Button, Field } from '../src/ui/kit';

const BACKGROUND = require('../assets/intro-background.jpg');

/**
 * Ativar o celular (ADR 0697; visual ADR 0798): CPF e o código de 6 números que o gestor gerou no ERP, em quadrinhos.
 * Um campo só por baixo dos quadrinhos, para o iPhone sugerir o código e colar de uma vez. Vale uma vez, por 24 horas.
 */
export default function Ativar() {
  const { activate } = useAuth();
  const [cpf, setCpf] = useState('');
  const [code, setCode] = useState('');
  const [codeFocus, setCodeFocus] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const codeRef = useRef<TextInputInstance>(null);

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
    <View style={styles.page}>
      <Image source={BACKGROUND} style={styles.bg} resizeMode="cover" />
      <View style={styles.veil} />
      <SafeAreaView style={{ flex: 1 }}>
        <StatusBar style="dark" />
        <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
          <ScrollView contentContainerStyle={styles.scroll} keyboardShouldPersistTaps="handled">
            <View style={styles.brandWrap}>
              <Image source={require('../assets/icon.png')} style={styles.icon} accessibilityLabel="Connect Ponto" />
              <Text style={styles.brand}>Ponto</Text>
              <Text style={styles.brandSub}>Connect Condomínios</Text>
            </View>
            <View style={styles.card}>
              <Text style={styles.eyebrow}>Primeiro acesso</Text>
              <Text style={styles.title}>Ativar este celular</Text>
              <Text style={styles.lead}>Use o código de 6 números que o gestor passou. Vale uma vez, por 24 horas.</Text>
              <Field label="CPF" value={cpf} onChangeText={setCpf} mask="cpf" autoComplete="off" returnKeyType="next" onSubmitEditing={() => codeRef.current?.focus()} />
              <View style={{ gap: 6 }}>
                <Text style={styles.label}>Código de ativação</Text>
                <Pressable onPress={() => codeRef.current?.focus()} style={styles.boxes} accessible={false}>
                  {Array.from({ length: 6 }, (_, i) => {
                    const on = codeFocus && (i === code.length || (i === 5 && code.length === 6));
                    return (
                      <View key={i} style={[styles.box, on && styles.boxOn]}>
                        <Text style={styles.boxText}>{code[i] ?? ''}</Text>
                      </View>
                    );
                  })}
                  <TextInput
                    ref={codeRef}
                    value={code}
                    onChangeText={(t) => setCode(t.replace(/\D/g, '').slice(0, 6))}
                    onFocus={() => setCodeFocus(true)}
                    onBlur={() => setCodeFocus(false)}
                    keyboardType="number-pad"
                    maxLength={6}
                    autoComplete="one-time-code"
                    textContentType="oneTimeCode"
                    onSubmitEditing={submit}
                    accessibilityLabel="Código de ativação, 6 números"
                    caretHidden
                    style={styles.hiddenInput}
                  />
                </Pressable>
              </View>
              {error ? (
                <Text style={styles.error} accessibilityLiveRegion="polite">
                  {error}
                </Text>
              ) : null}
              <Button title="Ativar este celular" onPress={submit} busy={busy} />
            </View>
            <View style={styles.note}>
              <Ionicons name="shield-checkmark-outline" size={18} color={colors.goldStrong} />
              <Text style={styles.noteText}>Um celular por pessoa. Ativar aqui desliga o celular usado antes. O ponto só vale no local de trabalho.</Text>
            </View>
          </ScrollView>
        </KeyboardAvoidingView>
      </SafeAreaView>
    </View>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: colors.accentSoft },
  bg: { ...StyleSheet.absoluteFill, width: '100%', height: '100%', opacity: 0.55 },
  veil: { ...StyleSheet.absoluteFill, backgroundColor: 'rgba(250,243,220,0.72)' },
  scroll: { flexGrow: 1, justifyContent: 'center', padding: space[5], gap: space[4] },
  brandWrap: { alignItems: 'center', gap: 2 },
  icon: { width: 84, height: 84, borderRadius: 20, marginBottom: space[2] },
  brand: { fontFamily: fonts.bold, fontSize: 24, color: colors.text },
  brandSub: { fontFamily: fonts.medium, fontSize: 13, color: colors.warning },
  card: {
    backgroundColor: colors.surface,
    borderRadius: 22,
    padding: space[5],
    gap: space[4],
    shadowColor: colors.sidebar,
    shadowOpacity: 0.1,
    shadowRadius: 20,
    shadowOffset: { width: 0, height: 10 },
    elevation: 3,
  },
  eyebrow: { fontFamily: fonts.semibold, fontSize: 12, letterSpacing: 0.8, textTransform: 'uppercase', color: colors.goldStrong },
  title: { fontFamily: fonts.bold, fontSize: 21, color: colors.text, marginTop: -space[3] },
  lead: { fontFamily: fonts.regular, fontSize: 13.5, lineHeight: 19, color: colors.muted, marginTop: -space[2] },
  label: { fontFamily: fonts.medium, fontSize: 14, color: colors.text },
  boxes: { flexDirection: 'row', justifyContent: 'space-between', gap: 6 },
  box: { flex: 1, maxWidth: 48, height: 54, borderRadius: 13, borderWidth: 1.5, borderColor: colors.border, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  boxOn: { borderColor: colors.brand, backgroundColor: colors.brandSoft },
  boxText: { fontFamily: fonts.bold, fontSize: 24, color: colors.text },
  hiddenInput: { ...StyleSheet.absoluteFill, opacity: 0.02, color: 'transparent', fontSize: 1 },
  error: { fontFamily: fonts.medium, fontSize: 14, color: colors.danger },
  note: { flexDirection: 'row', gap: 10, alignItems: 'flex-start', paddingHorizontal: space[2] },
  noteText: { flex: 1, fontFamily: fonts.regular, fontSize: 12.5, lineHeight: 18, color: colors.muted },
});
