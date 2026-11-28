import Ionicons from '@expo/vector-icons/Ionicons';
import { router } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useAuth } from '../../src/auth/AuthContext';
import { currentMonth, dmy, hm, kinds, shiftMonth } from '../../src/lib/clock';
import { MONTHS } from '../../src/lib/format';
import { useResource } from '../../src/lib/useResource';
import { colors, fonts, radius, space } from '../../src/theme';
import { Body, Button, Card, Empty, ErrorBox, Loading, Screen } from '../../src/ui/kit';

const WEEK = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];

function monthLabel(month: string): string {
  const [y, m] = month.split('-').map(Number);
  return `${MONTHS[m - 1]} de ${y}`;
}

/** Espelho do mês: horas de cada dia, dias sem saída e o pedido de ajuste. Tocar numa marcação pede para desconsiderar. */
export default function Mes() {
  const { api } = useAuth();
  const [month, setMonth] = useState(currentMonth());
  const { data, error, loading, refreshing, reload } = useResource(() => api.month(month), [month]);
  const isCurrent = month >= currentMonth();

  return (
    <Screen title="Mês" subtitle={monthLabel(month)} tab refreshing={refreshing} onRefresh={reload}>
      <View style={styles.nav}>
        <Pressable onPress={() => setMonth(shiftMonth(month, -1))} accessibilityRole="button" accessibilityLabel="Mês anterior" style={styles.navBtn}>
          <Ionicons name="chevron-back" size={20} color={colors.brandStrong} />
        </Pressable>
        <Text style={styles.navText}>{monthLabel(month)}</Text>
        <Pressable
          onPress={() => !isCurrent && setMonth(shiftMonth(month, 1))}
          disabled={isCurrent}
          accessibilityRole="button"
          accessibilityLabel="Próximo mês"
          style={[styles.navBtn, isCurrent && { opacity: 0.3 }]}
        >
          <Ionicons name="chevron-forward" size={20} color={colors.brandStrong} />
        </Pressable>
      </View>

      {error ? <ErrorBox error={error} onRetry={reload} /> : null}
      {!data && loading ? <Loading /> : null}
      {data ? (
        <>
          <Card>
            <View style={styles.totals}>
              <View style={styles.total}>
                <Text style={styles.totalValue}>{data.hours}</Text>
                <Body muted style={styles.small}>trabalhadas</Body>
              </View>
              <View style={styles.total}>
                <Text style={[styles.totalValue, data.incomplete_days > 0 && { color: colors.danger }]}>{data.incomplete_days}</Text>
                <Body muted style={styles.small}>dia(s) sem saída</Body>
              </View>
              <View style={styles.total}>
                <Text style={styles.totalValue}>{data.pending_adjustments}</Text>
                <Body muted style={styles.small}>ajuste(s) pendente(s)</Body>
              </View>
            </View>
            <Button title="Pedir ajuste" variant="secondary" onPress={() => router.push('/ajuste')} />
          </Card>
          {data.days.length === 0 ? <Empty text="Nenhuma marcação neste mês." /> : null}
          {data.days.map((d) => {
            const k = kinds(d.punches);
            const weekday = WEEK[new Date(`${d.date}T12:00:00Z`).getUTCDay()];
            return (
              <Card key={d.date}>
                <View style={styles.dayHead}>
                  <Text style={styles.day}>
                    {dmy(d.date)} <Text style={styles.small}>{weekday}</Text>
                  </Text>
                  <Text style={[styles.dayHours, d.incomplete && { color: colors.danger }]}>{d.incomplete ? 'sem saída' : d.hours}</Text>
                </View>
                <View style={styles.punches}>
                  {d.punches.map((p, i) => (
                    <Pressable
                      key={p.id}
                      onPress={() => router.push({ pathname: '/ajuste', params: { punch: String(p.id), label: `${k[i]} de ${dmy(d.date)} às ${hm(p.punched_at)}` } })}
                      accessibilityRole="button"
                      accessibilityLabel={`${k[i]} às ${hm(p.punched_at)}. Toque para pedir para desconsiderar.`}
                      style={styles.chip}
                    >
                      <Text style={styles.chipKind}>{k[i] === 'Entrada' ? 'E' : 'S'}</Text>
                      <Text style={styles.chipTime}>{hm(p.punched_at)}</Text>
                    </Pressable>
                  ))}
                </View>
              </Card>
            );
          })}
          <Body muted style={styles.note}>O turno da noite conta no dia em que começou. Para corrigir uma marcação, toque nela e peça para desconsiderar.</Body>
        </>
      ) : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  nav: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  navBtn: { width: 44, height: 44, borderRadius: radius.pill, backgroundColor: colors.brandSoft, alignItems: 'center', justifyContent: 'center' },
  navText: { fontFamily: fonts.semibold, fontSize: 16, color: colors.text },
  totals: { flexDirection: 'row', gap: space[3], marginBottom: space[3] },
  total: { flex: 1, alignItems: 'center' },
  totalValue: { fontFamily: fonts.bold, fontSize: 22, color: colors.brandStrong },
  small: { fontSize: 12, color: colors.muted, fontFamily: fonts.regular },
  dayHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'baseline' },
  day: { fontFamily: fonts.semibold, fontSize: 15, color: colors.text },
  dayHours: { fontFamily: fonts.bold, fontSize: 15, color: colors.brandStrong },
  punches: { flexDirection: 'row', flexWrap: 'wrap', gap: space[2], marginTop: space[2] },
  chip: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: space[3], minHeight: 36, borderRadius: radius.pill, backgroundColor: colors.surfaceMuted },
  chipKind: { fontFamily: fonts.bold, fontSize: 12, color: colors.accent },
  chipTime: { fontFamily: fonts.semibold, fontSize: 14, color: colors.text },
  note: { fontSize: 13, lineHeight: 19 },
});
