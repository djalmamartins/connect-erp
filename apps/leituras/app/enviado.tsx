import Ionicons from '@expo/vector-icons/Ionicons';
import { router, useLocalSearchParams } from 'expo-router';
import { StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { count } from '../src/lib/format';
import { useWork } from '../src/lib/WorkContext';
import { competenceLabel } from '../src/lib/reading';
import { colors, fonts, radius, space } from '../src/theme';
import { Body, Button, Card } from '../src/ui/kit';

/**
 * Resultado do envio (ADR 0695): quantas leituras chegaram ao ERP, quantas foram marcadas para olhar (fora do normal),
 * quantas foram puladas e quantas ficaram esperando internet. Também aparece quando o prédio termina.
 */
export default function Enviado() {
  const p = useLocalSearchParams<{ sent?: string; flagged?: string; failed?: string; waiting?: string; skipped?: string; condominium?: string; done?: string }>();
  const work = useWork();
  const insets = useSafeAreaInsets();
  const finished = p.done === '1';
  const building = work.building;
  const pending = work.pendingFor(building?.id ?? null);
  const skipped = finished ? work.queue.skips.filter((s) => s.condominiumId === building?.id).length : Number(p.skipped ?? 0);
  const sent = Number(p.sent ?? 0);
  const flagged = Number(p.flagged ?? 0);
  const failed = finished ? pending.filter((i) => i.error).length : Number(p.failed ?? 0);
  const waiting = finished ? pending.filter((i) => !i.error).length : Number(p.waiting ?? 0);

  const title = finished ? 'Prédio concluído' : sent > 0 ? `${count(sent, 'leitura', 'leituras')} no ERP` : waiting > 0 ? 'Sem internet agora' : 'Nada enviado';
  const rows: { icon: 'checkmark' | 'alert' | 'remove' | 'cloud-offline' | 'close'; fg: string; bg: string; text: string }[] = [];
  if (!finished && sent - flagged > 0) rows.push({ icon: 'checkmark', fg: colors.success, bg: colors.successSoft, text: `${count(sent - flagged, 'pronta', 'prontas')} para a cobrança da unidade` });
  if (!finished && flagged > 0) rows.push({ icon: 'alert', fg: colors.warning, bg: colors.warningSoft, text: `${flagged} fora do normal: aparecem marcadas na tela Leituras do ERP, com a foto` });
  if (skipped > 0) rows.push({ icon: 'remove', fg: colors.danger, bg: colors.dangerSoft, text: `${skipped === 1 ? '1 pulada fica' : `${skipped} puladas ficam`} para a próxima visita` });
  if (waiting > 0) rows.push({ icon: 'cloud-offline', fg: colors.info, bg: colors.infoSoft, text: `${waiting === 1 ? '1 guardada no celular, vai' : `${waiting} guardadas no celular, vão`} quando a internet voltar` });
  if (failed > 0) rows.push({ icon: 'close', fg: colors.danger, bg: colors.dangerSoft, text: `${failed} voltaram do ERP com aviso: veja na aba Enviar` });
  if (finished && rows.length === 0) rows.push({ icon: 'checkmark', fg: colors.success, bg: colors.successSoft, text: 'Todas as leituras do prédio estão no ERP' });

  return (
    <View style={[styles.page, { paddingTop: insets.top + space[7], paddingBottom: insets.bottom + space[5] }]}>
      <View style={styles.badge}>
        <Ionicons name={sent > 0 || finished ? 'checkmark' : 'cloud-offline'} size={52} color="#fff" />
      </View>
      <Text style={styles.title}>{title}</Text>
      <Body muted style={styles.sub}>
        {[p.condominium || building?.name, competenceLabel(work.competence).toLowerCase()].filter(Boolean).join(' · ')}
      </Body>
      <Card style={styles.card}>
        {rows.map((r, i) => (
          <View key={i} style={[styles.row, i > 0 && styles.rowLine]}>
            <View style={[styles.dot, { backgroundColor: r.bg }]}>
              <Ionicons name={r.icon} size={15} color={r.fg} />
            </View>
            <Text style={styles.rowText}>{r.text}</Text>
          </View>
        ))}
      </Card>
      <View style={{ gap: space[3], marginTop: 'auto' }}>
        <Button title="Voltar ao início" onPress={() => router.dismissAll()} />
        {failed > 0 || waiting > 0 ? <Button title="Ver a aba Enviar" variant="secondary" onPress={() => { router.dismissAll(); router.navigate('/enviar'); }} /> : null}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: colors.surface, paddingHorizontal: space[5], alignItems: 'stretch' },
  badge: { width: 96, height: 96, borderRadius: 48, backgroundColor: colors.brand, alignSelf: 'center', alignItems: 'center', justifyContent: 'center' },
  title: { fontFamily: fonts.bold, fontSize: 26, color: colors.text, textAlign: 'center', marginTop: space[5] },
  sub: { textAlign: 'center', marginTop: space[1] },
  card: { marginTop: space[6], paddingVertical: space[1] },
  row: { flexDirection: 'row', alignItems: 'center', gap: space[3], paddingVertical: space[3] },
  rowLine: { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.border },
  dot: { width: 28, height: 28, borderRadius: radius.pill, alignItems: 'center', justifyContent: 'center' },
  rowText: { flex: 1, fontFamily: fonts.regular, fontSize: 14, lineHeight: 20, color: colors.text },
});
