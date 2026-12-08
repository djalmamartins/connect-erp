import Ionicons from '@expo/vector-icons/Ionicons';
import { Children, type ComponentProps, type ReactNode } from 'react';
import { ActivityIndicator, Modal, Pressable, StyleSheet, Text, View, type StyleProp, type ViewStyle } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { initials } from '../lib/portaria';
import { colors, fonts, radius, space } from '../theme';

/**
 * Peças do visual novo do Portaria (ADR 0795, revisão de 07/12/2026, cor de hoje: vinho e dourado): lista num cartão só,
 * quadrado da unidade, segmento com contadores, folha de baixo, botão fixo, avatar com iniciais e botões em pílula.
 */
type IconName = ComponentProps<typeof Ionicons>['name'];

export function SectionLabel({ children, count, tone = 'brand', icon }: { children: ReactNode; count?: number; tone?: 'brand' | 'warning' | 'success'; icon?: IconName }) {
  const t = TONE[tone];
  return (
    <View style={s.section}>
      {icon ? <Ionicons name={icon} size={14} color={tone === 'warning' ? colors.warning : colors.muted} /> : null}
      <Text style={[s.sectionText, tone === 'warning' && { color: colors.warning }]}>{children}</Text>
      {count !== undefined ? (
        <View style={[s.count, { backgroundColor: t.bg }]}>
          <Text style={[s.countText, { color: t.fg }]}>{count}</Text>
        </View>
      ) : null}
    </View>
  );
}

/** Várias linhas num cartão só, com fio entre elas. */
export function ListCard({ children, style }: { children: ReactNode; style?: StyleProp<ViewStyle> }) {
  const items = Children.toArray(children).filter(Boolean);
  return (
    <View style={[s.listCard, style]}>
      {items.map((child, i) => (
        <View key={i} style={i > 0 ? s.divider : undefined}>
          {child}
        </View>
      ))}
    </View>
  );
}

export function ListRow({
  left,
  title,
  subtitle,
  right,
  onPress,
  accessibilityLabel,
  children,
}: {
  left?: ReactNode;
  title: string;
  subtitle?: string;
  right?: ReactNode;
  onPress?: () => void;
  accessibilityLabel?: string;
  children?: ReactNode;
}) {
  const body = (
    <>
      <View style={s.row}>
        {left}
        <View style={{ flex: 1, minWidth: 0 }}>
          <Text style={s.rowTitle} numberOfLines={2}>
            {title}
          </Text>
          {subtitle ? <Text style={s.rowSubtitle}>{subtitle}</Text> : null}
        </View>
        {right ?? (onPress ? <Ionicons name="chevron-forward" size={18} color={colors.faint} /> : null)}
      </View>
      {children}
    </>
  );
  if (!onPress) return <View style={s.rowWrap}>{body}</View>;
  return (
    <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={accessibilityLabel ?? title} style={({ pressed }) => [s.rowWrap, pressed && { backgroundColor: colors.surfaceMuted }]}>
      {body}
    </Pressable>
  );
}

const TONE = {
  brand: { bg: colors.brandSoft, fg: colors.brandStrong },
  warning: { bg: colors.warningSoft, fg: colors.warning },
  success: { bg: colors.successSoft, fg: colors.success },
  dark: { bg: colors.dark, fg: colors.onBrand },
} as const;

/** Quadrado com o número da unidade (402) ou um ícone. */
export function UnitTile({ text, icon, tone = 'brand', size = 46 }: { text?: string; icon?: IconName; tone?: keyof typeof TONE; size?: number }) {
  const t = TONE[tone];
  return (
    <View style={[s.tile, { width: Math.max(size, text && text.length > 3 ? size + 10 : size), height: size, borderRadius: size * 0.27, backgroundColor: t.bg }]}>
      {icon ? <Ionicons name={icon} size={size * 0.48} color={t.fg} /> : <Text style={[s.tileText, { color: t.fg, fontSize: size * 0.36 }]}>{text}</Text>}
    </View>
  );
}

export function Avatar({ name, color = colors.brand, size = 48 }: { name: string; color?: string; size?: number }) {
  return (
    <View style={[s.avatar, { width: size, height: size, borderRadius: size / 2, backgroundColor: color }]}>
      <Text style={[s.avatarText, { fontSize: size * 0.36 }]}>{initials(name)}</Text>
    </View>
  );
}

/** Segmento com contador (Esperando 6 | Chegaram hoje 3). */
export function Segmented<T extends string>({ options, value, onChange }: { options: { value: T; label: string; count?: number; dot?: string }[]; value: T; onChange: (v: T) => void }) {
  return (
    <View style={s.seg} accessibilityRole="tablist">
      {options.map((o) => {
        const on = o.value === value;
        return (
          <Pressable key={o.value} onPress={() => onChange(o.value)} accessibilityRole="tab" accessibilityState={{ selected: on }} accessibilityLabel={o.label} style={[s.segItem, on && s.segOn]}>
            {o.dot ? <View style={[s.dot, { backgroundColor: o.dot }]} /> : null}
            <Text style={[s.segText, on && { color: colors.onBrand }]}>{o.label}</Text>
            {o.count !== undefined ? (
              <View style={[s.count, { backgroundColor: on ? 'rgba(255,255,255,0.2)' : colors.surfaceMuted }]}>
                <Text style={[s.countText, { color: on ? colors.onBrand : colors.muted }]}>{o.count}</Text>
              </View>
            ) : null}
          </Pressable>
        );
      })}
    </View>
  );
}

/** Botão em pílula: "+ Chegou" no topo das abas, escolhas de pessoa, assuntos prontos. */
export function Pill({
  label,
  icon,
  onPress,
  variant = 'outline',
  size = 'md',
  accessibilityLabel,
}: {
  label: string;
  icon?: IconName;
  onPress?: () => void;
  variant?: 'solid' | 'outline' | 'dashed' | 'soft' | 'line';
  size?: 'sm' | 'md' | 'lg';
  accessibilityLabel?: string;
}) {
  const solid = variant === 'solid';
  const color = solid ? colors.onBrand : variant === 'outline' ? colors.text : colors.brandStrong;
  const h = size === 'lg' ? 42 : size === 'sm' ? 36 : 40;
  return (
    <Pressable
      onPress={onPress}
      disabled={!onPress}
      accessibilityRole="button"
      accessibilityState={{ selected: solid }}
      accessibilityLabel={accessibilityLabel ?? label}
      style={({ pressed }) => [
        s.pill,
        { height: h, borderRadius: h / 2 },
        solid && { backgroundColor: colors.brand, borderColor: colors.brand },
        variant === 'dashed' && { borderStyle: 'dashed', borderColor: colors.accentLine, borderWidth: 1.5 },
        variant === 'soft' && { backgroundColor: colors.brandSoft, borderColor: colors.brandSoft },
        variant === 'line' && { borderColor: colors.accentLine, borderWidth: 1.5, borderRadius: radius.md },
        pressed && { opacity: 0.75 },
      ]}
    >
      {icon ? <Ionicons name={icon} size={size === 'sm' ? 15 : 17} color={color} /> : null}
      <Text style={[s.pillText, { color }, size === 'sm' && { fontSize: 13.5 }]}>{label}</Text>
    </Pressable>
  );
}

/** Ação no topo das abas Visitas e Encomendas ("+ Chegou"). */
export function HeaderAction({ label, icon = 'add', onPress }: { label: string; icon?: IconName; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={label} style={({ pressed }) => [s.headerAction, pressed && { opacity: 0.8 }]}>
      <Ionicons name={icon} size={18} color={colors.onBrand} />
      <Text style={s.headerActionText}>{label}</Text>
    </Pressable>
  );
}

/** Botão principal largo, com ícone (pé das telas e folhas de baixo). */
export function MainButton({ title, icon, onPress, disabled, busy }: { title: string; icon?: IconName; onPress: () => void; disabled?: boolean; busy?: boolean }) {
  const off = disabled || busy;
  return (
    <Pressable
      onPress={onPress}
      disabled={off}
      accessibilityRole="button"
      accessibilityLabel={title}
      accessibilityState={{ disabled: !!off, busy: !!busy }}
      style={({ pressed }) => [s.main, pressed && { opacity: 0.85 }, off && { opacity: 0.45 }]}
    >
      {busy ? <ActivityIndicator color={colors.onBrand} /> : icon ? <Ionicons name={icon} size={20} color={colors.onBrand} /> : null}
      <Text style={s.mainText} numberOfLines={1}>
        {title}
      </Text>
    </Pressable>
  );
}

/** Folha de baixo (marcar saída, registrar retirada, devolver achado). Toca fora ou em Voltar para fechar. */
export function Sheet({ visible, onClose, children }: { visible: boolean; onClose: () => void; children: ReactNode }) {
  const insets = useSafeAreaInsets();
  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose} statusBarTranslucent>
      <Pressable style={s.backdrop} onPress={onClose} accessibilityLabel="Fechar" />
      <View style={[s.sheet, { paddingBottom: insets.bottom + space[5] }]}>
        <View style={s.grabber} />
        <View style={{ width: '100%', maxWidth: 560, alignSelf: 'center', gap: space[3] }}>{children}</View>
      </View>
    </Modal>
  );
}

export function SheetCancel({ onPress, label = 'Voltar' }: { onPress: () => void; label?: string }) {
  return (
    <Pressable onPress={onPress} accessibilityRole="button" hitSlop={8} style={{ alignSelf: 'center', paddingVertical: space[2] }}>
      <Text style={{ fontFamily: fonts.semibold, fontSize: 15, color: colors.muted }}>{label}</Text>
    </Pressable>
  );
}

/** Rótulo pequeno de campo, acima de pílulas e quadrados. */
export function FieldLabel({ children }: { children: ReactNode }) {
  return <Text style={s.fieldLabel}>{children}</Text>;
}

/** Selo pequeno (Prevista hoje, Autorizada sempre, 6 dias). */
export function Tag({ text, tone = 'neutral', icon }: { text: string; tone?: 'neutral' | 'success' | 'warning' | 'brand'; icon?: IconName }) {
  const t = tone === 'neutral' ? { bg: colors.surfaceMuted, fg: colors.muted } : TONE[tone];
  return (
    <View style={[s.tag, { backgroundColor: t.bg }]}>
      {icon ? <Ionicons name={icon} size={12} color={t.fg} /> : null}
      <Text style={[s.tagText, { color: t.fg }]}>{text}</Text>
    </View>
  );
}

const s = StyleSheet.create({
  section: { flexDirection: 'row', alignItems: 'center', gap: 6, marginTop: space[3] },
  sectionText: { fontFamily: fonts.semibold, fontSize: 13, letterSpacing: 0.6, textTransform: 'uppercase', color: colors.muted },
  count: { minWidth: 22, height: 22, borderRadius: 11, paddingHorizontal: 6, alignItems: 'center', justifyContent: 'center' },
  countText: { fontFamily: fonts.bold, fontSize: 12 },
  listCard: {
    backgroundColor: colors.surface,
    borderRadius: 18,
    borderWidth: StyleSheet.hairlineWidth,
    borderColor: colors.border,
    overflow: 'hidden',
  },
  divider: { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.border },
  rowWrap: { paddingHorizontal: 14, paddingVertical: 12 },
  row: { flexDirection: 'row', alignItems: 'center', gap: space[3] },
  rowTitle: { fontFamily: fonts.semibold, fontSize: 15.5, color: colors.text },
  rowSubtitle: { fontFamily: fonts.regular, fontSize: 13, color: colors.muted, marginTop: 2 },
  tile: { alignItems: 'center', justifyContent: 'center', flexShrink: 0 },
  tileText: { fontFamily: fonts.bold },
  avatar: { alignItems: 'center', justifyContent: 'center', flexShrink: 0 },
  avatarText: { fontFamily: fonts.bold, color: '#fff' },
  seg: { flexDirection: 'row', backgroundColor: colors.surface, borderWidth: StyleSheet.hairlineWidth, borderColor: colors.border, borderRadius: 14, padding: 4, gap: 4 },
  segItem: { flex: 1, minHeight: 42, borderRadius: 11, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingHorizontal: 6 },
  segOn: { backgroundColor: colors.dark },
  segText: { fontFamily: fonts.semibold, fontSize: 14.5, color: colors.muted },
  dot: { width: 9, height: 9, borderRadius: 5 },
  pill: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 15, borderWidth: StyleSheet.hairlineWidth, borderColor: colors.border, backgroundColor: colors.surface },
  pillText: { fontFamily: fonts.semibold, fontSize: 15 },
  headerAction: { flexDirection: 'row', alignItems: 'center', gap: 6, height: 42, paddingHorizontal: 16, borderRadius: 21, backgroundColor: colors.brand },
  headerActionText: { fontFamily: fonts.semibold, fontSize: 15, color: colors.onBrand },
  main: { minHeight: 54, borderRadius: 15, backgroundColor: colors.brand, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: space[2], paddingHorizontal: space[4] },
  mainText: { fontFamily: fonts.semibold, fontSize: 16.5, color: colors.onBrand, flexShrink: 1 },
  backdrop: { flex: 1, backgroundColor: 'rgba(20,10,14,0.45)' },
  sheet: { backgroundColor: colors.surface, borderTopLeftRadius: 26, borderTopRightRadius: 26, paddingHorizontal: 18, paddingTop: 10 },
  grabber: { width: 40, height: 5, borderRadius: 3, backgroundColor: colors.border, alignSelf: 'center', marginBottom: space[4] },
  fieldLabel: { fontFamily: fonts.semibold, fontSize: 14, color: colors.text, marginTop: space[2] },
  tag: { flexDirection: 'row', alignItems: 'center', gap: 4, borderRadius: radius.pill, paddingHorizontal: 10, height: 24 },
  tagText: { fontFamily: fonts.semibold, fontSize: 12 },
});
