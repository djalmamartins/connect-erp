import Ionicons from '@expo/vector-icons/Ionicons';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import type { Kind, Progress } from '../api/leituras';
import { KIND_LABEL } from '../lib/reading';
import { colors, fonts, kindTone, radius, space } from '../theme';

/** Ícone do tipo de relógio num quadrado de cor suave (água azul, gás laranja, energia dourada). */
export function KindIcon({ kind, size = 36 }: { kind: Kind; size?: number }) {
  const tone = kindTone[kind] ?? { fg: colors.brand, bg: colors.brandSoft, icon: 'speedometer' as const };
  return (
    <View style={[styles.kindIcon, { width: size, height: size, borderRadius: size * 0.28, backgroundColor: tone.bg }]}>
      <Ionicons name={tone.icon} size={size * 0.55} color={tone.fg} />
    </View>
  );
}

/** Barra de progresso de um tipo: "18 de 32". */
export function KindProgress({ kind, progress }: { kind: Kind; progress: Progress[Kind] }) {
  const total = progress?.total ?? 0;
  const done = Math.min(total, progress?.done ?? 0);
  return (
    <View style={styles.kindRow} accessible accessibilityLabel={`${KIND_LABEL[kind]}: ${done} de ${total} lidos`}>
      <KindIcon kind={kind} />
      <View style={{ flex: 1 }}>
        <View style={styles.kindHead}>
          <Text style={styles.kindName}>{KIND_LABEL[kind]}</Text>
          <Text style={styles.kindCount}>
            <Text style={styles.kindCountStrong}>{done}</Text> de {total}
          </Text>
        </View>
        <View style={styles.bar}>
          <View style={[styles.barFill, { width: `${total > 0 ? Math.round((done / total) * 100) : 0}%` }]} />
        </View>
      </View>
    </View>
  );
}

export function Chips<T extends string>({ options, value, onChange }: { options: { value: T; label: string }[]; value: T; onChange: (v: T) => void }) {
  return (
    <View style={styles.chips} accessibilityRole="radiogroup">
      {options.map((o) => {
        const active = o.value === value;
        return (
          <Pressable key={o.value} onPress={() => onChange(o.value)} accessibilityRole="radio" accessibilityState={{ selected: active }} style={[styles.chip, active && styles.chipActive]}>
            <Text style={[styles.chipText, active && styles.chipTextActive]}>{o.label}</Text>
          </Pressable>
        );
      })}
    </View>
  );
}

export function Tag({ text, tone }: { text: string; tone: 'warning' | 'danger' | 'success' | 'info' }) {
  const map = {
    warning: [colors.warningSoft, colors.warning],
    danger: [colors.dangerSoft, colors.danger],
    success: [colors.successSoft, colors.success],
    info: [colors.infoSoft, colors.info],
  } as const;
  const [bg, fg] = map[tone];
  return (
    <View style={[styles.tag, { backgroundColor: bg }]}>
      <Text style={[styles.tagText, { color: fg }]}>{text}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  kindIcon: { alignItems: 'center', justifyContent: 'center' },
  kindRow: { flexDirection: 'row', alignItems: 'center', gap: space[3], paddingVertical: space[2] },
  kindHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'baseline' },
  kindName: { fontFamily: fonts.semibold, fontSize: 16, color: colors.text },
  kindCount: { fontFamily: fonts.regular, fontSize: 13, color: colors.muted },
  kindCountStrong: { fontFamily: fonts.bold, color: colors.text },
  bar: { height: 8, borderRadius: 8, backgroundColor: colors.surfaceMuted, overflow: 'hidden', marginTop: 6 },
  barFill: { height: '100%', borderRadius: 8, backgroundColor: colors.brand },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: space[2] },
  chip: { paddingHorizontal: 14, paddingVertical: 8, borderRadius: radius.pill, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border },
  chipActive: { backgroundColor: colors.text, borderColor: colors.text },
  chipText: { fontFamily: fonts.semibold, fontSize: 13, color: colors.text },
  chipTextActive: { color: '#fff' },
  tag: { paddingHorizontal: 8, paddingVertical: 3, borderRadius: 8 },
  tagText: { fontFamily: fonts.bold, fontSize: 11 },
});
