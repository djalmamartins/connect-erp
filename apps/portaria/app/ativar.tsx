import Ionicons from '@expo/vector-icons/Ionicons';
import { useRef, useState } from 'react';
import { Image, KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, View, type TextInputInstance } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { ApiError } from '../src/api/client';
import { useAuth } from '../src/auth/AuthContext';
import { formatCode, isCompleteCode } from '../src/lib/portaria';
import { colors, fonts, space } from '../src/theme';
import { MainButton } from '../src/ui/blocks';

/**
 * Primeira vez no tablet: o código de 8 letras que a Connect gera em Portaria › App da portaria (vale 24 h, uma vez só).
 * Visual de 07/12 (ADR 0795): topo vinho com o ícone e o código em 8 quadrinhos; o campo de verdade fica por trás.
 */
export default function Activate() {
  const { activate } = useAuth();
  const insets = useSafeAreaInsets();
  const input = useRef<TextInputInstance>(null);
  const [code, setCode] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const letters = code.replace('-', '').split('');

  async function submit() {
    if (!isCompleteCode(code)) return;
    setBusy(true);
    setError(null);
    try {
      await activate(code);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Não foi possível ativar. Tente de novo.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <KeyboardAvoidingView style={{ flex: 1, backgroundColor: colors.canvas }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <ScrollView contentContainerStyle={{ flexGrow: 1, paddingBottom: insets.bottom + space[6] }} keyboardShouldPersistTaps="handled">
        <View style={[styles.hero, { paddingTop: insets.top + space[7] }]}>
          <Image source={require('../assets/icon.png')} style={styles.icon} accessibilityIgnoresInvertColors />
          <Text style={styles.title} accessibilityRole="header">
            Connect Portaria
          </Text>
          <Text style={styles.lead}>Ative este aparelho com o código que a Connect gerou no ERP, em Portaria › App da portaria.</Text>
        </View>
        <View style={styles.inner}>
          <View style={styles.card}>
            <Text style={styles.label}>Código de ativação</Text>
            <Pressable onPress={() => input.current?.focus()} accessibilityRole="none" style={styles.boxes}>
              {Array.from({ length: 8 }, (_, i) => {
                const filled = i < letters.length;
                const current = i === letters.length;
                return (
                  <View key={i} style={styles.boxWrap}>
                    {i === 4 ? <View style={styles.dash} /> : null}
                    <View style={[styles.box, filled && styles.boxOn, current && styles.boxCurrent, !!error && styles.boxError]}>
                      <Text style={styles.boxText}>{letters[i] ?? ''}</Text>
                    </View>
                  </View>
                );
              })}
              <TextInput
                ref={input}
                value={code}
                onChangeText={(t) => {
                  setCode(formatCode(t));
                  setError(null);
                }}
                autoCapitalize="characters"
                autoCorrect={false}
                autoFocus
                maxLength={9}
                accessibilityLabel="Código de ativação"
                onSubmitEditing={() => void submit()}
                style={styles.hidden}
                caretHidden
              />
            </Pressable>
            {error ? (
              <Text style={styles.error}>{error}</Text>
            ) : (
              <View style={styles.hint}>
                <Ionicons name="time-outline" size={14} color={colors.muted} />
                <Text style={styles.hintText}>Vale por 24 horas e uma vez só</Text>
              </View>
            )}
            <MainButton title="Ativar este aparelho" icon="key-outline" onPress={submit} busy={busy} disabled={!isCompleteCode(code)} />
          </View>
          <View style={styles.privacy}>
            <Ionicons name="lock-closed" size={17} color={colors.gold} />
            <Text style={styles.privacyText}>
              O app mostra só o que a portaria precisa: primeiro nome dos moradores, visitas autorizadas e encomendas. Os registros ficam guardados por 1 ano (LGPD).
            </Text>
          </View>
        </View>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  hero: { backgroundColor: colors.dark, alignItems: 'center', paddingHorizontal: space[6], paddingBottom: 120, borderBottomLeftRadius: 30, borderBottomRightRadius: 30 },
  icon: { width: 104, height: 104, borderRadius: 24 },
  title: { fontFamily: fonts.bold, fontSize: 28, color: colors.onBrand, marginTop: space[4] },
  lead: { fontFamily: fonts.regular, fontSize: 15, lineHeight: 22, color: colors.darkMuted, textAlign: 'center', marginTop: space[2], maxWidth: 380 },
  inner: { width: '100%', maxWidth: 460, alignSelf: 'center', paddingHorizontal: space[4], marginTop: -96, gap: space[5] },
  card: {
    backgroundColor: colors.surface,
    borderRadius: 20,
    padding: space[5],
    gap: space[3],
    shadowColor: '#22191c',
    shadowOpacity: 0.12,
    shadowRadius: 24,
    shadowOffset: { width: 0, height: 10 },
    elevation: 4,
  },
  label: { fontFamily: fonts.semibold, fontSize: 14, color: colors.text },
  boxes: { flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: 6 },
  boxWrap: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  dash: { width: 8, height: 2, backgroundColor: colors.faint },
  box: { width: 36, height: 48, borderRadius: 10, borderWidth: 1.5, borderColor: colors.border, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.surface },
  boxOn: { borderColor: colors.brand, backgroundColor: colors.brandSoft },
  boxCurrent: { borderColor: colors.gold },
  boxError: { borderColor: colors.danger },
  boxText: { fontFamily: fonts.bold, fontSize: 21, color: colors.brandStrong },
  hidden: { position: 'absolute', opacity: 0, width: '100%', height: '100%' },
  hint: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6 },
  hintText: { fontFamily: fonts.regular, fontSize: 13, color: colors.muted },
  error: { fontFamily: fonts.medium, fontSize: 14, color: colors.danger, textAlign: 'center' },
  privacy: { flexDirection: 'row', gap: space[3], alignItems: 'flex-start' },
  privacyText: { flex: 1, fontFamily: fonts.regular, fontSize: 13, lineHeight: 19, color: colors.muted },
});
