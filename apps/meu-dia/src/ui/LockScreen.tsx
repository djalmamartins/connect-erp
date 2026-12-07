import Ionicons from '@expo/vector-icons/Ionicons';
import { StatusBar } from 'expo-status-bar';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Image, Pressable, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useAuth } from '../auth/AuthContext';
import { dialog } from './Dialog';
import { colors, fonts, space } from '../theme';
import { Body } from './kit';
import { firstName } from '../lib/day';
import { meuDiaOutbox } from '../lib/meuDiaStores';

/**
 * Trava do Meu Dia (ADR 0667): o app já tem a sessão do aparelho, falta só o Face ID / digital.
 * Pede sozinha ao abrir; se a pessoa cancelar, fica o botão para tentar de novo ou entrar com a senha.
 */
export function LockScreen() {
  const { biometric, unlock, logout, lastLogin, lastName } = useAuth();
  const [saved, setSaved] = useState(0);
  useEffect(() => {
    // Quantas ações guardadas sem internet esperam no celular (ADR 0791): a trava avisa que estão a salvo.
    meuDiaOutbox.read().then((st) => setSaved(st.items.length), () => setSaved(0));
  }, []);
  const [busy, setBusy] = useState(false);
  const [failed, setFailed] = useState(false);
  const asked = useRef(false);

  // O primeiro pedido é automático; se a pessoa cancelar, a trava fica limpa com o botão (ADR 0797).
  // "Não deu certo" só aparece quando o toque no botão falha.
  const tryUnlock = useCallback(
    async (auto = false) => {
      setBusy(true);
      const ok = await unlock();
      setFailed(!ok && !auto);
      setBusy(false);
    },
    [unlock],
  );

  useEffect(() => {
    if (!asked.current) {
      asked.current = true;
      void tryUnlock(true);
    }
  }, [tryUnlock]);

  async function usePassword() {
    if (await dialog.confirm({ title: 'Entrar com e-mail e senha', message: 'O app vai sair deste aparelho e pedir o e-mail e a senha do ERP de novo.', confirm: 'Continuar', undo: true, undoText: 'É só entrar de novo com o seu e-mail e a senha.' })) {
      await logout();
    }
  }

  const icon = biometric.label === 'Face ID' || biometric.label === 'reconhecimento facial' ? 'scan-outline' : 'finger-print';
  const name = firstName(lastName);
  return (
    <SafeAreaView style={styles.page}>
      <Image source={require('../../assets/intro-background.jpg')} style={StyleSheet.absoluteFill} resizeMode="cover" accessible={false} />
      <StatusBar style="light" />
      <View style={styles.body}>
        {/* Desenho de 07/12 (ADR 0797), igual ao Leituras e ao SAC: ícone e nome do app, "Olá de novo" e um botão só. */}
        <Image source={require('../../assets/icon.png')} style={styles.icon} accessibilityLabel="Meu Dia" />
        <Text style={styles.app}>Meu Dia</Text>
        <View style={styles.card}>
          <Text style={styles.hello}>Olá de novo{name ? ',' : ''}</Text>
          {name ? <Text style={styles.name}>{name}</Text> : null}
          {!name && lastLogin ? <Body muted style={styles.center}>{lastLogin}</Body> : null}
          {failed ? <Body muted style={styles.center}>Não deu certo. Toque no botão para tentar de novo.</Body> : null}
          <Pressable onPress={() => void tryUnlock()} disabled={busy} accessibilityRole="button" accessibilityLabel={`Abrir com ${biometric.label}`} style={({ pressed }) => [styles.primary, (pressed || busy) && { opacity: 0.8 }]}>
            <Ionicons name={icon} size={20} color={colors.onBrand} />
            <Text style={styles.primaryText}>Abrir com {biometric.label}</Text>
          </Pressable>
          <Pressable onPress={usePassword} accessibilityRole="button" hitSlop={8}>
            <Text style={styles.link}>Entrar com e-mail e senha</Text>
          </Pressable>
        </View>
        {saved > 0 ? <Text style={styles.saved}>{saved === 1 ? '1 ação guardada neste celular continua a salvo.' : `${saved} ações guardadas neste celular continuam a salvo.`}</Text> : null}
      </View>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: colors.sidebar },
  body: { flex: 1, justifyContent: 'center', alignItems: 'center', padding: space[5] },
  icon: { width: 96, height: 96, borderRadius: 24, borderWidth: 2, borderColor: 'rgba(255,255,255,0.45)' },
  app: { fontFamily: fonts.bold, fontSize: 26, color: colors.onBrand, marginTop: space[3], marginBottom: space[6] },
  card: { alignSelf: 'stretch', backgroundColor: colors.surface, borderRadius: 24, padding: space[6], gap: space[2], alignItems: 'stretch' },
  hello: { fontFamily: fonts.regular, fontSize: 15, color: colors.muted, textAlign: 'center' },
  name: { fontFamily: fonts.bold, fontSize: 22, color: colors.text, textAlign: 'center', marginBottom: space[3] },
  primary: { height: 56, borderRadius: 14, backgroundColor: colors.brand, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: space[2], marginTop: space[2] },
  primaryText: { fontFamily: fonts.semibold, fontSize: 16, color: colors.onBrand },
  link: { fontFamily: fonts.semibold, fontSize: 14.5, color: colors.brand, textAlign: 'center', marginTop: space[3] },
  saved: { fontFamily: fonts.regular, fontSize: 12.5, color: '#f0dc95', textAlign: 'center', marginTop: space[5] },
  center: { textAlign: 'center' },
});
