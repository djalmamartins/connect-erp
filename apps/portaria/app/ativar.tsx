import { useState } from 'react';
import { Image, KeyboardAvoidingView, Platform, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { ApiError } from '../src/api/client';
import { useAuth } from '../src/auth/AuthContext';
import { formatCode, isCompleteCode } from '../src/lib/portaria';
import { colors, fonts, space } from '../src/theme';
import { Body, Button, Card, Field } from '../src/ui/kit';

/** Primeira vez no tablet: o código de 8 letras que a Connect gera em Portaria › App da portaria (vale 24 h, uma vez só). */
export default function Activate() {
  const { activate } = useAuth();
  const insets = useSafeAreaInsets();
  const [code, setCode] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function submit() {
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
    <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <ScrollView contentContainerStyle={[styles.wrap, { paddingTop: insets.top + space[7] }]} keyboardShouldPersistTaps="handled">
        <View style={styles.inner}>
          <Image source={require('../assets/icon.png')} style={styles.icon} accessibilityIgnoresInvertColors />
          <Text style={styles.title} accessibilityRole="header">
            Connect Portaria
          </Text>
          <Body muted style={{ textAlign: 'center' }}>
            Ative este aparelho com o código que a Connect gerou no ERP, em Portaria › App da portaria.
          </Body>
          <Card>
            <Field
              label="Código de ativação"
              value={code}
              onChangeText={(t) => setCode(formatCode(t))}
              autoCapitalize="characters"
              autoCorrect={false}
              placeholder="ABCD-EF23"
              maxLength={9}
              error={error ?? undefined}
              hint="Vale por 24 horas e uma vez só."
              onSubmitEditing={() => isCompleteCode(code) && void submit()}
            />
            <Button title="Ativar este aparelho" onPress={submit} busy={busy} disabled={!isCompleteCode(code)} />
          </Card>
          <Body muted style={styles.privacy}>
            O app mostra só o que a portaria precisa: primeiro nome dos moradores, visitas autorizadas e encomendas. Os
            registros ficam guardados por 1 ano (LGPD).
          </Body>
        </View>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  wrap: { flexGrow: 1, padding: space[4], backgroundColor: colors.canvas },
  inner: { width: '100%', maxWidth: 460, alignSelf: 'center', gap: space[4] },
  icon: { width: 96, height: 96, borderRadius: 22, alignSelf: 'center' },
  title: { fontFamily: fonts.bold, fontSize: 28, color: colors.text, textAlign: 'center' },
  privacy: { fontSize: 13, textAlign: 'center' },
});
