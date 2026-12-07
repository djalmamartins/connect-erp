import Ionicons from '@expo/vector-icons/Ionicons';
import { router, type Href } from 'expo-router';
import type { ComponentProps, ReactNode } from 'react';
import { Pressable, StyleSheet, Switch, Text, View } from 'react-native';
import { useAuth } from '../../src/auth/AuthContext';
import { count, initials } from '../../src/lib/format';
import { ocrAvailable } from '../../src/lib/ocr';
import { useWork } from '../../src/lib/WorkContext';
import { colors, fonts, radius, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Card, Screen } from '../../src/ui/kit';

type IconName = ComponentProps<typeof Ionicons>['name'];

/** Conta (ADR 0793): quem está conectado e as opções do aparelho em lista, com Sair no fim. */
export default function Conta() {
  const { me, logout, biometric, setBiometric } = useAuth();
  const { queue } = useWork();
  const waiting = queue.items.length;

  async function toggleBiometric(on: boolean) {
    const ok = await setBiometric(on);
    if (ok) dialog.toast(on ? `O app vai pedir ${biometric.label} ao abrir` : `${biometric.label} desligado`);
  }

  async function signOut() {
    if (
      await dialog.confirm({
        title: 'Sair do Leituras?',
        message: waiting > 0 ? `${count(waiting, 'leitura ainda não foi enviada e será apagada', 'leituras ainda não foram enviadas e serão apagadas')} deste celular.` : 'As leituras já estão no ERP.',
        confirm: 'Sair',
      })
    ) {
      await logout();
    }
  }

  return (
    <Screen title="Conta" tab>
      <Card style={styles.person}>
        <View style={styles.avatar}>
          <Text style={styles.avatarText}>{initials(me?.name)}</Text>
        </View>
        <View style={{ flex: 1 }}>
          <Text style={styles.name} numberOfLines={1}>
            {me?.name ?? ''}
          </Text>
          <Text style={styles.small}>
            {me?.role?.name ?? 'Equipe'}
            {me?.can_record_meters === false ? ' · só consulta as leituras' : ''}
          </Text>
          <Text style={styles.small} numberOfLines={1}>
            {me?.email ?? ''}
          </Text>
        </View>
      </Card>

      <Card style={styles.list}>
        {biometric.available ? (
          <Row
            icon="scan"
            title={`Abrir com ${biometric.label}`}
            text="Pede de novo depois de 5 minutos fora do app, sem digitar a senha."
            right={<Switch value={biometric.enabled} onValueChange={(on) => void toggleBiometric(on)} trackColor={{ true: colors.brand, false: colors.border }} accessibilityLabel={`Abrir com ${biometric.label}`} />}
          />
        ) : null}
        <Row
          icon="text"
          tone={ocrAvailable() ? 'brand' : 'warning'}
          title="Leitura automática do número"
          text={ocrAvailable() ? 'O celular lê os números na foto, sem mandar a imagem para fora. Confira antes de confirmar.' : 'Só no app instalado. Aqui, digite o número que aparece no relógio.'}
          right={<Text style={[styles.chip, ocrAvailable() ? styles.chipOn : styles.chipOff]}>{ocrAvailable() ? 'Ligada' : 'Desligada'}</Text>}
        />
        <Row icon="notifications" title="Aviso do dia da leitura" text="Todo dia 28 às 8h. Se cair no sábado ou no domingo, vem na sexta antes." />
        <Row
          icon={waiting > 0 ? 'cloud-upload' : 'cloud-done'}
          tone={waiting > 0 ? 'info' : 'brand'}
          title="Guardadas no celular"
          text={waiting > 0 ? `${count(waiting, 'leitura espera', 'leituras esperam')} envio. Vão sozinhas quando o sinal voltar.` : 'Nada esperando envio.'}
          onPress={() => router.navigate('/enviar' as Href)}
        />
      </Card>

      <Pressable onPress={() => void signOut()} accessibilityRole="button" style={({ pressed }) => [styles.out, pressed && { opacity: 0.7 }]}>
        <Ionicons name="log-out-outline" size={19} color={colors.danger} />
        <Text style={styles.outText}>Sair deste aparelho</Text>
      </Pressable>
    </Screen>
  );
}

const TONES = {
  brand: [colors.brand, colors.brandSoft],
  warning: [colors.warning, colors.warningSoft],
  info: [colors.info, colors.infoSoft],
} as const;

function Row({ icon, title, text, right, onPress, tone = 'brand' }: { icon: IconName; title: string; text: string; right?: ReactNode; onPress?: () => void; tone?: keyof typeof TONES }) {
  const [fg, bg] = TONES[tone];
  const body = (
    <>
      <View style={[styles.rowIcon, { backgroundColor: bg }]}>
        <Ionicons name={icon} size={18} color={fg} />
      </View>
      <View style={{ flex: 1 }}>
        <Text style={styles.rowTitle}>{title}</Text>
        <Text style={styles.small}>{text}</Text>
      </View>
      {right ?? (onPress ? <Ionicons name="chevron-forward" size={18} color={colors.faint} /> : null)}
    </>
  );
  return onPress ? (
    <Pressable onPress={onPress} accessibilityRole="button" style={({ pressed }) => [styles.row, pressed && { opacity: 0.6 }]}>
      {body}
    </Pressable>
  ) : (
    <View style={styles.row}>{body}</View>
  );
}

const styles = StyleSheet.create({
  person: { flexDirection: 'row', alignItems: 'center', gap: space[4] },
  avatar: { width: 60, height: 60, borderRadius: 30, backgroundColor: colors.sidebar, alignItems: 'center', justifyContent: 'center' },
  avatarText: { fontFamily: fonts.bold, fontSize: 22, color: colors.sidebarInk },
  name: { fontFamily: fonts.bold, fontSize: 18, color: colors.text },
  small: { fontFamily: fonts.regular, fontSize: 13, color: colors.muted, lineHeight: 18 },
  list: { paddingVertical: space[1] },
  row: { flexDirection: 'row', alignItems: 'center', gap: space[3], paddingVertical: space[3] },
  rowIcon: { width: 36, height: 36, borderRadius: 11, alignItems: 'center', justifyContent: 'center' },
  rowTitle: { fontFamily: fonts.semibold, fontSize: 15, color: colors.text },
  chip: { fontFamily: fonts.semibold, fontSize: 12, paddingHorizontal: 9, paddingVertical: 5, borderRadius: radius.pill, overflow: 'hidden' },
  chipOn: { color: colors.brand, backgroundColor: colors.brandSoft },
  chipOff: { color: colors.warning, backgroundColor: colors.warningSoft },
  out: { height: 50, borderRadius: 14, borderWidth: 1.5, borderColor: '#f1c4be', flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: space[2] },
  outText: { fontFamily: fonts.semibold, fontSize: 15.5, color: colors.danger },
});
