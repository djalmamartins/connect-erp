import Ionicons from '@expo/vector-icons/Ionicons';
import { StyleSheet, Text, View } from 'react-native';
import { savedLabel } from '../lib/offlineCopy';
import { colors, fonts, radius, space } from '../theme';

/**
 * Faixa do trabalho sem internet (ADR 0788): amarela quando a tela mostra a cópia guardada no celular, azul quando há
 * coisas guardadas esperando o sinal. Some quando tudo chegou ao ERP. Este arquivo é igual nos apps da equipe.
 */
export function OfflineBanner({ staleAt, waiting, noun = ['item guardado', 'itens guardados'] }: { staleAt: string | null; waiting: number; noun?: [string, string] }) {
  if (!staleAt && waiting === 0) return null;
  const count = waiting === 1 ? `1 ${noun[0]}` : `${waiting} ${noun[1]}`;
  const offline = staleAt !== null;
  const text = offline
    ? `Sem internet. Mostrando a cópia ${savedLabel(staleAt, new Date())}.${waiting > 0 ? ` ${count} no celular, vai sozinho quando o sinal voltar.` : ' Pode continuar: o que você fizer fica guardado.'}`
    : `${count} no celular. Vai sozinho para o ERP assim que o sinal ajudar.`;
  return (
    <View style={[styles.box, offline ? styles.offline : styles.waiting]} accessibilityRole="alert">
      <Ionicons name={offline ? 'cloud-offline-outline' : 'cloud-upload-outline'} size={18} color={offline ? colors.warning : colors.info} />
      <Text style={[styles.text, { color: offline ? colors.warning : colors.info }]}>{text}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  box: { flexDirection: 'row', alignItems: 'center', gap: space[2], borderRadius: radius.md, padding: space[3] },
  offline: { backgroundColor: colors.warningSoft },
  waiting: { backgroundColor: colors.infoSoft },
  text: { flex: 1, fontFamily: fonts.medium, fontSize: 13 },
});
