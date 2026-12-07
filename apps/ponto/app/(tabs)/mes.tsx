import Ionicons from '@expo/vector-icons/Ionicons';
import { router } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useAuth } from '../../src/auth/AuthContext';
import { currentMonth, dmy, hm, kinds, shiftMonth } from '../../src/lib/clock';
import { MONTHS, today } from '../../src/lib/format';
import { useResource } from '../../src/lib/useResource';
import { dayParts, duration, lastDayOf, monthBars } from '../../src/lib/visual';
import { colors, fonts, radius, space } from '../../src/theme';
import { Empty, ErrorBox, Loading, Screen } from '../../src/ui/kit';

function monthName(month: string): string {
  const [, m] = month.split('-').map(Number);
  const name = MONTHS[m! - 1] ?? '';
  return name.charAt(0).toUpperCase() + name.slice(1);
}

/**
 * Espelho do mês (ADR 0794): total grande com barrinhas por dia, selos de dia sem saída e de ajuste esperando, e cada
 * dia numa linha. Tocar numa marcação pede para desconsiderar; no dia sem saída, "Pedir ajuste" já abre o dia.
 */
export default function Mes() {
  const { api } = useAuth();
  const [month, setMonth] = useState(currentMonth());
  const { data, error, loading, refreshing, reload } = useResource(() => api.month(month), [month]);
  const isCurrent = month >= currentMonth();
  const year = month.slice(0, 4);
  const bars = data ? monthBars(data.days, month, lastDayOf(month, currentMonth(), new Date().getDate())) : [];
  const worked = data ? data.days.filter((d) => d.minutes > 0).length : 0;
  const todayIso = today();

  const nav = (
    <View style={styles.nav}>
      <Pressable onPress={() => setMonth(shiftMonth(month, -1))} accessibilityRole="button" accessibilityLabel="Mês anterior" style={styles.navBtn}>
        <Ionicons name="chevron-back" size={19} color={colors.brandStrong} />
      </Pressable>
      <Pressable
        onPress={() => !isCurrent && setMonth(shiftMonth(month, 1))}
        disabled={isCurrent}
        accessibilityRole="button"
        accessibilityLabel="Próximo mês"
        style={[styles.navBtn, isCurrent && { opacity: 0.35 }]}
      >
        <Ionicons name="chevron-forward" size={19} color={colors.brandStrong} />
      </Pressable>
    </View>
  );

  return (
    <Screen title={monthName(month)} eyebrow={`Espelho do ponto · ${year}`} right={nav} tab refreshing={refreshing} onRefresh={reload}>
      {error ? <ErrorBox error={error} onRetry={reload} /> : null}
      {!data && loading ? <Loading /> : null}
      {data ? (
        <>
          <View style={styles.hero}>
            <View style={styles.totalRow}>
              <Text style={styles.total}>{duration(data.minutes)}</Text>
              <Text style={styles.totalSub}>trabalhadas{worked ? ` em ${worked} ${worked === 1 ? 'dia' : 'dias'}` : ''}</Text>
            </View>
            <View style={styles.bars} accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
              {bars.map((b) => (
                <View key={b.day} style={styles.barCol}>
                  <View style={[styles.bar, { height: Math.max(3, b.ratio * 34), backgroundColor: b.incomplete && !(isCurrent && b.day === new Date().getDate()) ? '#ff9d90' : b.ratio > 0 ? colors.gold : 'rgba(255,255,255,0.12)' }]} />
                </View>
              ))}
            </View>
            <View style={styles.chips}>
              {data.incomplete_days > 0 ? (
                <View style={[styles.chip, { backgroundColor: 'rgba(240,110,95,0.18)' }]}>
                  <Ionicons name="alert-circle" size={14} color="#ffb3a8" />
                  <Text style={[styles.chipText, { color: '#ffb3a8' }]}>{data.incomplete_days === 1 ? '1 dia sem saída' : `${data.incomplete_days} dias sem saída`}</Text>
                </View>
              ) : null}
              {data.pending_adjustments > 0 ? (
                <View style={[styles.chip, { backgroundColor: 'rgba(236,210,122,0.16)' }]}>
                  <Ionicons name="time-outline" size={14} color={colors.gold} />
                  <Text style={[styles.chipText, { color: colors.gold }]}>
                    {data.pending_adjustments === 1 ? '1 ajuste esperando' : `${data.pending_adjustments} ajustes esperando`}
                  </Text>
                </View>
              ) : null}
              <Pressable onPress={() => router.push('/ajuste')} accessibilityRole="button" style={[styles.chip, { backgroundColor: 'rgba(255,255,255,0.12)' }]}>
                <Ionicons name="create-outline" size={14} color="#ffffff" />
                <Text style={[styles.chipText, { color: '#ffffff' }]}>Pedir ajuste</Text>
              </Pressable>
            </View>
          </View>

          {data.days.length === 0 ? <Empty text="Nenhuma marcação neste mês." /> : null}
          {data.days.length > 0 ? (
            <View style={styles.list}>
              {data.days.map((d, n) => {
                const k = kinds(d.punches);
                const { day, week } = dayParts(d.date);
                // Hoje ainda pode bater a saída: só vira "sem saída" depois.
                const isToday = d.date === todayIso;
                const missing = d.incomplete && !isToday;
                return (
                  <View key={d.date} style={[styles.day, n > 0 && styles.dayBorder]}>
                    <View style={styles.dayDate}>
                      <Text style={[styles.dayNum, isToday && { color: colors.brand }]}>{day}</Text>
                      <Text style={styles.dayWeek}>{week}</Text>
                    </View>
                    <View style={styles.punches}>
                      {d.punches.map((p, i) => (
                        <Pressable
                          key={p.id}
                          onPress={() => router.push({ pathname: '/ajuste', params: { punch: String(p.id), label: `${k[i]} de ${dmy(d.date)} às ${hm(p.punched_at)}` } })}
                          accessibilityRole="button"
                          accessibilityLabel={`${k[i]} às ${hm(p.punched_at)}. Toque para pedir para desconsiderar.`}
                          hitSlop={4}
                          style={styles.punch}
                        >
                          <Text style={[styles.punchKind, { color: k[i] === 'Entrada' ? colors.success : colors.goldStrong }]}>{k[i] === 'Entrada' ? 'E' : 'S'}</Text>
                          <Text style={styles.punchTime}>{hm(p.punched_at)}</Text>
                          {p.method === 'qr' ? <Ionicons name="qr-code-outline" size={11} color={colors.faint} /> : null}
                          {p.method === 'adjustment' ? <Ionicons name="create-outline" size={11} color={colors.faint} /> : null}
                        </Pressable>
                      ))}
                      {missing ? (
                        <Pressable onPress={() => router.push({ pathname: '/ajuste', params: { dia: d.date } })} accessibilityRole="button" style={styles.fix}>
                          <Text style={styles.fixText}>Pedir ajuste ›</Text>
                        </Pressable>
                      ) : null}
                    </View>
                    <Text style={[styles.dayHours, missing && { color: colors.danger }, isToday && { color: colors.brand }]}>
                      {isToday ? 'hoje' : missing ? 'sem saída' : duration(d.minutes)}
                    </Text>
                  </View>
                );
              })}
            </View>
          ) : null}
          <Text style={styles.note}>O turno da noite conta no dia em que começou. Para tirar uma marcação errada, toque nela.</Text>
        </>
      ) : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  nav: { flexDirection: 'row', gap: space[2], marginBottom: 6 },
  navBtn: { width: 40, height: 40, borderRadius: 20, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, alignItems: 'center', justifyContent: 'center' },
  hero: { backgroundColor: colors.sidebar, borderRadius: 22, padding: space[4] },
  totalRow: { flexDirection: 'row', alignItems: 'flex-end', gap: 10 },
  total: { fontFamily: fonts.bold, fontSize: 38, lineHeight: 42, letterSpacing: -1, color: '#ffffff' },
  totalSub: { fontFamily: fonts.regular, fontSize: 13, color: '#c9bde8', paddingBottom: 5 },
  bars: { flexDirection: 'row', alignItems: 'flex-end', gap: 3, height: 40, marginTop: 14 },
  barCol: { flex: 1, maxWidth: 14, justifyContent: 'flex-end' },
  bar: { borderRadius: 4 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: space[2], marginTop: space[3] },
  chip: { flexDirection: 'row', alignItems: 'center', gap: 6, height: 30, paddingHorizontal: 11, borderRadius: radius.pill },
  chipText: { fontFamily: fonts.semibold, fontSize: 13 },
  list: { backgroundColor: colors.surface, borderRadius: 18, borderWidth: StyleSheet.hairlineWidth, borderColor: colors.border, paddingHorizontal: 14 },
  day: { flexDirection: 'row', alignItems: 'center', gap: space[3], paddingVertical: 10 },
  dayBorder: { borderTopWidth: 1, borderTopColor: colors.border },
  dayDate: { width: 38, alignItems: 'center' },
  dayNum: { fontFamily: fonts.bold, fontSize: 19, color: colors.text },
  dayWeek: { fontFamily: fonts.regular, fontSize: 11, color: colors.muted },
  punches: { flex: 1, flexDirection: 'row', flexWrap: 'wrap', columnGap: 12, rowGap: 4 },
  punch: { flexDirection: 'row', alignItems: 'center', gap: 4, minHeight: 24 },
  punchKind: { fontFamily: fonts.bold, fontSize: 10 },
  punchTime: { fontFamily: fonts.semibold, fontSize: 13.5, color: colors.text, fontVariant: ['tabular-nums'] },
  fix: { width: '100%' },
  fixText: { fontFamily: fonts.semibold, fontSize: 12, color: colors.brand },
  dayHours: { fontFamily: fonts.bold, fontSize: 14, color: colors.brandStrong },
  note: { fontFamily: fonts.regular, fontSize: 13, lineHeight: 19, color: colors.muted },
});
