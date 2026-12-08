import Ionicons from '@expo/vector-icons/Ionicons';
import { CameraView, useCameraPermissions } from 'expo-camera';
import { router } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useAuth } from '../src/auth/AuthContext';
import { usePunch } from '../src/lib/PunchContext';
import { colors, fonts, radius, space } from '../src/theme';
import { dialog } from '../src/ui/Dialog';
import { Button } from '../src/ui/kit';

/**
 * QR code da portaria (ADR 0697): para quando o GPS está fraco dentro do prédio. O QR só vale perto do prédio, então
 * a localização continua sendo lida; foto do QR usada de longe é recusada pelo servidor.
 */
export default function Qr() {
  const insets = useSafeAreaInsets();
  const [permission, requestPermission] = useCameraPermissions();
  const { punch, busy } = usePunch();
  const { me } = useAuth();
  const [torch, setTorch] = useState(false);
  const handled = useRef(false);

  useEffect(() => {
    if (permission && !permission.granted && permission.canAskAgain) void requestPermission();
  }, [permission, requestPermission]);

  async function onScan(value: string) {
    if (handled.current || busy) return;
    if (!value.startsWith('connectponto:')) {
      dialog.toast('Este QR não é o do ponto.');
      return;
    }
    handled.current = true;
    const result = await punch(value);
    if (result.kind === 'done') {
      router.replace({ pathname: '/comprovante', params: { data: JSON.stringify(result.receipt), novo: '1', tipo: me?.next === 'out' ? 'Saída' : 'Entrada' } });
      return;
    }
    if (result.kind === 'saved') {
      await dialog.notice({ title: 'Guardado no celular', message: 'Sem internet agora. A marcação vai sozinha quando a internet voltar.', tone: 'success' });
      router.back();
      return;
    }
    if (result.kind === 'refused') {
      await dialog.notice({ title: result.title, message: result.message, tone: 'error' });
    }
    handled.current = false;
  }

  if (!permission) return <View style={styles.page} />;
  if (!permission.granted) {
    return (
      <View style={[styles.page, styles.center, { padding: space[5], paddingTop: insets.top + space[5] }]}>
        <Text style={styles.title}>Câmera desligada para o app</Text>
        <Text style={styles.text}>Para ler o QR code da portaria, permita a câmera nos Ajustes do celular.</Text>
        <Button title="Permitir a câmera" onPress={() => void requestPermission()} />
        <Button title="Voltar" variant="secondary" onPress={() => router.back()} />
      </View>
    );
  }

  return (
    <View style={styles.page}>
      <CameraView
        style={StyleSheet.absoluteFill}
        facing="back"
        enableTorch={torch}
        barcodeScannerSettings={{ barcodeTypes: ['qr'] }}
        onBarcodeScanned={({ data }) => void onScan(data)}
      />
      <View style={[styles.top, { paddingTop: insets.top + space[3] }]}>
        <Pressable onPress={() => router.back()} accessibilityRole="button" accessibilityLabel="Fechar" style={styles.round}>
          <Ionicons name="close" size={24} color="#fff" />
        </Pressable>
        <Pressable onPress={() => setTorch((t) => !t)} accessibilityRole="button" accessibilityLabel={torch ? 'Desligar a lanterna' : 'Ligar a lanterna'} style={styles.round}>
          <Ionicons name={torch ? 'flash' : 'flash-outline'} size={22} color="#fff" />
        </Pressable>
      </View>
      <View style={styles.frameWrap} pointerEvents="none">
        <View style={styles.frame} />
      </View>
      <View style={[styles.bottom, { paddingBottom: insets.bottom + space[5] }]}>
        {busy ? <ActivityIndicator color="#fff" /> : null}
        <Text style={styles.hint}>{busy ? 'Conferindo o local…' : 'Aponte para o QR code colado na portaria.'}</Text>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: '#0e0b14' },
  center: { justifyContent: 'center', gap: space[4] },
  title: { fontFamily: fonts.bold, fontSize: 20, color: '#fff' },
  text: { fontFamily: fonts.regular, fontSize: 15, lineHeight: 21, color: '#e4def0' },
  top: { position: 'absolute', left: 0, right: 0, top: 0, flexDirection: 'row', justifyContent: 'space-between', paddingHorizontal: space[4] },
  round: { width: 44, height: 44, borderRadius: radius.pill, backgroundColor: 'rgba(0,0,0,0.45)', alignItems: 'center', justifyContent: 'center' },
  frameWrap: { position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, alignItems: 'center', justifyContent: 'center' },
  frame: { width: 240, height: 240, borderRadius: 24, borderWidth: 4, borderColor: colors.gold },
  bottom: { position: 'absolute', left: 0, right: 0, bottom: 0, alignItems: 'center', gap: space[2], paddingHorizontal: space[5] },
  hint: { fontFamily: fonts.semibold, fontSize: 16, color: '#fff', textAlign: 'center' },
});
