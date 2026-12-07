import Ionicons from '@expo/vector-icons/Ionicons';
import { StatusBar } from 'expo-status-bar';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Image, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useAuth } from '../auth/AuthContext';
import { storage as queueStorage } from '../lib/queue';
import { dialog } from './Dialog';
import { colors, fonts, space } from '../theme';
import { Body, Button } from './kit';

/**
 * Trava do Connect Leituras (ADR 0789, a mesma do Meu Dia, ADR 0667): o app já tem a sessão do aparelho, falta só o Face ID / digital.
 * Pede sozinha ao abrir; se a pessoa cancelar, fica o botão para tentar de novo ou entrar com a senha.
 * Desde o ADR 0793 mostra o ícone e o nome do Leituras, como a tela de entrar, e lembra que as leituras guardadas ficam.
 */
export function LockScreen() {
  const { biometric, unlock, logout, lastLogin } = useAuth();
  const [waiting, setWaiting] = useState(0);
  useEffect(() => {
    void queueStorage.read().then((q) => setWaiting(q.items.length));
  }, []);
  const [busy, setBusy] = useState(false);
  const [failed, setFailed] = useState(false);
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
  }, [tryUnlock]);

  async function usePassword() {
    if (await dialog.confirm({ title: 'Entrar com e-mail e senha', message: 'O app vai sair deste aparelho e pedir o e-mail e a senha do ERP de novo.', confirm: 'Continuar', undo: true, undoText: 'É só entrar de novo com o seu e-mail e a senha.' })) {
      await logout();
    }
  }

  const icon = biometric.label === 'Face ID' || biometric.label === 'reconhecimento facial' ? 'scan-outline' : 'finger-print';
  return (
    <SafeAreaView style={styles.page}>
      <Image source={require('../../assets/intro-background.jpg')} style={StyleSheet.absoluteFill} resizeMode="cover" accessible={false} />
      <StatusBar style="dark" />
      <View style={styles.body}>
        <View style={styles.brandBox}>
          <Image source={require('../../assets/icon.png')} style={styles.icon} accessibilityLabel="Connect Leituras" />
          <Text style={styles.brand}>Leituras</Text>
        </View>
        <View style={styles.card}>
          <View style={styles.badge}>
            <Ionicons name={icon} size={30} color={colors.brand} />
          </View>
          <Text style={styles.title}>Olá de novo</Text>
          {lastLogin ? <Body muted style={styles.center}>{lastLogin}</Body> : null}
          {failed ? <Body muted style={styles.center}>Não deu certo. Toque no botão para tentar de novo.</Body> : null}
          <Button title={`Abrir com ${biometric.label}`} onPress={tryUnlock} busy={busy} />
          <Button title="Entrar com e-mail e senha" variant="secondary" onPress={usePassword} />
        </View>
        {waiting > 0 ? (
          <Text style={styles.safe}>
            {waiting === 1 ? '1 leitura guardada neste celular continua a salvo.' : `${waiting} leituras guardadas neste celular continuam a salvo.`}
          </Text>
        ) : null}
      </View>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: colors.sidebar },
  body: { flex: 1, justifyContent: 'center', padding: space[5], gap: space[6] },
  brandBox: { alignItems: 'center', gap: space[3] },
  icon: { width: 96, height: 96, borderRadius: 24 },
  brand: { fontFamily: fonts.bold, fontSize: 26, color: '#0b5e36' },
  safe: { fontFamily: fonts.medium, fontSize: 13, color: '#3d6b57', textAlign: 'center' },
  card: { backgroundColor: colors.surface, borderRadius: 24, padding: space[5], gap: space[4], alignItems: 'stretch', shadowColor: colors.sidebar, shadowOpacity: 0.12, shadowRadius: 18, shadowOffset: { width: 0, height: 8 }, elevation: 3 },
  badge: { alignSelf: 'center', width: 64, height: 64, borderRadius: 32, backgroundColor: colors.brandSoft, alignItems: 'center', justifyContent: 'center' },
  title: { fontFamily: fonts.bold, fontSize: 22, color: colors.text, textAlign: 'center' },
  center: { textAlign: 'center' },
});
