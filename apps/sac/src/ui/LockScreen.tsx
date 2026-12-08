import Ionicons from '@expo/vector-icons/Ionicons';
import { StatusBar } from 'expo-status-bar';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Image, Pressable, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useAuth } from '../auth/AuthContext';
import { sacOutbox } from '../lib/sacStores';
import { colors, fonts, radius, space } from '../theme';
import { dialog } from './Dialog';
import { Button } from './kit';

/**
 * Trava do Connect SAC (ADR 0796, a mesma do Leituras e do Meu Dia): o app já tem a sessão do aparelho, falta só o
 * Face ID / digital. Ícone e nome do SAC sobre o fundo da abertura; pede sozinha ao abrir e, se a pessoa cancelar,
 * fica o botão para tentar de novo ou entrar com a senha. Avisa quando há envios guardados sem internet.
 */
export function LockScreen() {
  const { biometric, unlock, logout, lastLogin } = useAuth();
  const [busy, setBusy] = useState(false);
  const [failed, setFailed] = useState(false);
  const [saved, setSaved] = useState(0);
  const asked = useRef(false);

  const tryUnlock = useCallback(async () => {
    setBusy(true);
    const ok = await unlock();
    setFailed(!ok);
    setBusy(false);
  }, [unlock]);

  useEffect(() => {
    if (!asked.current) {
      asked.current = true;
      void tryUnlock();
    }
    void sacOutbox.read().then((s) => setSaved(s.items.length));
  }, [tryUnlock]);

  async function usePassword() {
    const extra = saved > 0 ? ' O que está guardado sem internet neste celular será apagado.' : '';
    if (await dialog.confirm({ title: 'Entrar com e-mail e senha', message: `O app vai sair deste aparelho e pedir o e-mail e a senha do ERP de novo.${extra}`, confirm: 'Continuar', undo: saved === 0, undoText: 'É só entrar de novo com o seu e-mail e a senha.' })) {
      await logout();
    }
  }

  const icon = biometric.label === 'Face ID' || biometric.label === 'reconhecimento facial' ? 'scan-outline' : 'finger-print';
  return (
    <SafeAreaView style={styles.page}>
      <Image source={require('../../assets/intro-background.jpg')} style={StyleSheet.absoluteFill} resizeMode="cover" accessible={false} />
      <StatusBar style="dark" />
      <View style={styles.body}>
        <View style={styles.brand}>
          <Image source={require('../../assets/icon.png')} style={styles.icon} accessibilityLabel="Connect SAC" />
          <Text style={styles.name}>SAC</Text>
        </View>
        <View style={styles.card}>
          <Text style={styles.hello}>Olá de novo</Text>
          {lastLogin ? <Text style={styles.login} numberOfLines={1}>{lastLogin}</Text> : null}
          {failed ? <Text style={styles.failed}>Não deu certo. Toque no botão para tentar de novo.</Text> : null}
          <Button title={`Abrir com ${biometric.label}`} icon={icon} onPress={tryUnlock} busy={busy} />
          <Pressable onPress={() => void usePassword()} accessibilityRole="button" hitSlop={8} style={styles.link}>
            <Text style={styles.linkText}>Entrar com e-mail e senha</Text>
          </Pressable>
        </View>
        {saved > 0 ? (
          <View style={styles.saved}>
            <Ionicons name="cloud-upload-outline" size={15} color={colors.brandStrong} />
            <Text style={styles.savedText}>
              {saved === 1 ? '1 envio guardado neste celular continua a salvo.' : `${saved} envios guardados neste celular continuam a salvo.`}
            </Text>
          </View>
        ) : null}
      </View>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: colors.surfaceMuted },
  body: { flex: 1, justifyContent: 'center', padding: space[5], gap: space[6] },
  brand: { alignItems: 'center', gap: space[3] },
  icon: { width: 96, height: 96, borderRadius: 24 },
  name: { fontFamily: fonts.bold, fontSize: 26, color: colors.brand },
  card: { backgroundColor: colors.surface, borderRadius: radius.xl + 4, padding: space[6], gap: space[3], shadowColor: colors.sidebar, shadowOpacity: 0.12, shadowRadius: 18, shadowOffset: { width: 0, height: 10 }, elevation: 4 },
  hello: { fontFamily: fonts.bold, fontSize: 22, color: colors.text, textAlign: 'center' },
  login: { fontFamily: fonts.regular, fontSize: 14, color: colors.muted, textAlign: 'center', marginTop: -6 },
  failed: { fontFamily: fonts.regular, fontSize: 14, color: colors.danger, textAlign: 'center' },
  link: { alignSelf: 'center', paddingVertical: space[2] },
  linkText: { fontFamily: fonts.semibold, fontSize: 15, color: colors.brand },
  saved: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6 },
  savedText: { fontFamily: fonts.medium, fontSize: 13, color: colors.brandStrong },
});
