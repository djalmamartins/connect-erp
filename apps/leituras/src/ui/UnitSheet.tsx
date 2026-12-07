import Ionicons from '@expo/vector-icons/Ionicons';
import { Modal, Pressable, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import type { Meter } from '../api/leituras';
import { formatReading, KIND_LABEL, type MeterState, type UnitGroup } from '../lib/reading';
import { colors, fonts, kindTone, radius, space } from '../theme';

/**
 * Folha de baixo da unidade (ADR 0793): ao tocar numa unidade em "Os dois", um cartão grande para cada relógio (Água,
 * Gás, Energia) com o lugar, a leitura anterior e o botão Ler. Pular a unidade fica discreto embaixo.
 */
export function UnitSheet({
  group,
  building,
  status,
  state,
  onPick,
  onSkip,
  onClose,
}: {
  group: UnitGroup | null;
  building: string;
  status: (m: Meter) => string;
  state: (m: Meter) => MeterState;
  onPick: (m: Meter) => void;
  onSkip: (g: UnitGroup) => void;
  onClose: () => void;
}) {
  const insets = useSafeAreaInsets();
  const open = group ? group.meters.filter((m) => state(m) === 'todo') : [];
  return (
    <Modal visible={group !== null} transparent animationType="slide" onRequestClose={onClose} statusBarTranslucent>
      <Pressable style={styles.backdrop} onPress={onClose} accessibilityRole="button" accessibilityLabel="Fechar" />
      {group ? (
        <View style={[styles.sheet, { paddingBottom: insets.bottom + space[5] }]}>
          <View style={styles.grab} />
          {building ? <Text style={styles.eyebrow}>{building}</Text> : null}
          <Text style={styles.title} accessibilityRole="header">
            {group.label}
          </Text>
          <Text style={styles.sub}>Qual relógio você vai ler agora?</Text>
          <View style={styles.cards}>
            {group.meters.map((m) => {
              const tone = kindTone[m.kind];
              const st = state(m);
              const read = st === 'done' || st === 'pending';
              return (
                <Pressable
                  key={m.meter_id}
                  onPress={() => onPick(m)}
                  accessibilityRole="button"
                  accessibilityLabel={`${KIND_LABEL[m.kind]}, ${status(m)}${m.where ? `, ${m.where}` : ''}`}
                  style={({ pressed }) => [styles.card, { backgroundColor: tone.bg, borderColor: `${tone.fg}33` }, pressed && { opacity: 0.75 }]}
                >
                  <View style={styles.iconBox}>
                    <Ionicons name={tone.icon} size={28} color={tone.fg} />
                  </View>
                  <View>
                    <Text style={styles.kind}>{KIND_LABEL[m.kind]}</Text>
                    {m.where ? (
                      <Text style={styles.where} numberOfLines={2}>
                        {m.where}
                      </Text>
                    ) : null}
                  </View>
                  <View>
                    <Text style={styles.prevLabel}>{read ? 'Leitura deste mês' : 'Anterior'}</Text>
                    <Text style={styles.prev}>
                      {read && m.reading ? formatReading(m.reading.reading) : read ? status(m) : formatReading(m.previous_reading)} {m.unit}
                    </Text>
                  </View>
                  <View style={[styles.go, { backgroundColor: read ? colors.surface : tone.fg }]}>
                    <Ionicons name={read ? 'create-outline' : 'camera'} size={16} color={read ? tone.fg : '#fff'} />
                    <Text style={[styles.goText, read && { color: tone.fg }]}>{read ? 'Corrigir' : 'Ler'}</Text>
                  </View>
                </Pressable>
              );
            })}
          </View>
          {open.length > 0 ? (
            <Pressable onPress={() => onSkip(group)} style={styles.skip} accessibilityRole="button" hitSlop={8}>
              <Ionicons name="play-skip-forward" size={15} color={colors.muted} />
              <Text style={styles.skipText}>Pular esta unidade (sem acesso)</Text>
            </Pressable>
          ) : null}
        </View>
      ) : null}
    </Modal>
  );
}

const styles = StyleSheet.create({
  backdrop: { position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, backgroundColor: 'rgba(13,46,39,0.4)' },
  sheet: {
    position: 'absolute',
    left: 0,
    right: 0,
    bottom: 0,
    backgroundColor: colors.surface,
    borderTopLeftRadius: 28,
    borderTopRightRadius: 28,
    paddingHorizontal: space[5],
    paddingTop: space[3],
  },
  grab: { width: 40, height: 5, borderRadius: 3, backgroundColor: '#d5ddd9', alignSelf: 'center', marginBottom: space[4] },
  eyebrow: { fontFamily: fonts.semibold, fontSize: 12.5, letterSpacing: 0.9, color: colors.muted, textTransform: 'uppercase' },
  title: { fontFamily: fonts.bold, fontSize: 28, letterSpacing: -0.5, color: colors.text, marginTop: 2 },
  sub: { fontFamily: fonts.regular, fontSize: 14, color: colors.muted, marginTop: 4, marginBottom: space[4] },
  cards: { flexDirection: 'row', gap: space[3] },
  card: { flex: 1, borderRadius: 20, borderWidth: 1.5, padding: 14, gap: 10 },
  iconBox: { width: 52, height: 52, borderRadius: 16, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  kind: { fontFamily: fonts.bold, fontSize: 19, color: colors.text },
  where: { fontFamily: fonts.regular, fontSize: 12.5, color: colors.muted, marginTop: 2 },
  prevLabel: { fontFamily: fonts.regular, fontSize: 12, color: colors.muted },
  prev: { fontFamily: fonts.semibold, fontSize: 15, color: colors.text },
  go: { height: 42, borderRadius: radius.md + 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6 },
  goText: { fontFamily: fonts.semibold, fontSize: 14.5, color: '#fff' },
  skip: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 7, marginTop: space[5] },
  skipText: { fontFamily: fonts.semibold, fontSize: 14.5, color: colors.muted },
});
