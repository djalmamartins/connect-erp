import Ionicons from '@expo/vector-icons/Ionicons';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useAuth } from '../../src/auth/AuthContext';
import { usePerson } from '../../src/auth/PersonContext';
import { addDays, eventTone, longDay, overdueItems, shortDay, stripTone } from '../../src/lib/day';
import { billActions, billTone } from '../../src/lib/bills';
import { eventActions } from '../../src/lib/eventActions';
import { money } from '../../src/lib/format';
import { useDay } from '../../src/lib/useDay';
import { colors, fonts, radius, space } from '../../src/theme';
import { Card, ErrorBox, Loading, Screen } from '../../src/ui/kit';
import { OfflineBanner } from '../../src/ui/OfflineBanner';
import { EVENT_TONE } from '../../src/ui/tones';
import { dayWithPending, useOfflineApi } from '../../src/lib/meuDiaOffline';
import { useOutbox } from '../../src/lib/OutboxContext';

/**
 * Semana: de segunda a domingo, com os compromissos de cada dia nas cores de Hoje (ADR 0665). Tocar no compromisso abre o
 * mesmo menu de Hoje (concluir, cancelar, adiar; ADR 0671); tocar no resto do dia abre o dia na aba Hoje.
 * Contas a pagar da semana (ADR 0706): cada uma no dia do vencimento, com o mesmo menu de Hoje (Paguei, Caiu, Não caiu).
 */
export default function Week() {
  const { me } = useAuth();
  const api = useOfflineApi();
  const outbox = useOutbox();
  const { person } = usePerson();
  const [anchor, setAnchor] = useState<string | undefined>(undefined);
  const personId = person && person.id !== me?.id ? person.id : null;
  // Sem internet, mostra a cópia da semana guardada no aparelho, a mesma de Hoje (ADR 0673).
  const { day: week, staleAt } = useDay(anchor, personId);
  useFocusEffect(
    useCallback(() => {
      void week.reload();
      // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []),
  );

  if (week.loading && !week.data) return <Loading />;
  const d = week.data ? dayWithPending(week.data, outbox.state.items) : null;
  const late = d ? overdueItems(d) : [];
  const first = d?.week[0]?.date;
  const last = d?.week[6]?.date;

  return (
    <Screen
      tab
      title="Semana"
      eyebrow={first && last ? `${shortDay(first)} a ${shortDay(last)}` : undefined}
      subtitle={personId && d ? `Dia de ${d.person.name}` : undefined}
      refreshing={week.refreshing}
      onRefresh={week.reload}
    >
      {week.error && !d ? <ErrorBox error={week.error} onRetry={week.reload} /> : null}
      {d ? <OfflineBanner staleAt={staleAt} waiting={outbox.waiting} noun={["ação guardada", "ações guardadas"]} /> : null}
      {d ? (
        <>
          <View style={styles.nav}>
            <NavButton icon="chevron-back" label="Semana anterior" onPress={() => setAnchor(addDays(d.date, -7))} />
            <Pressable onPress={() => setAnchor(undefined)} accessibilityRole="button" style={styles.navToday}>
              <Text style={styles.navTodayText}>Esta semana</Text>
            </Pressable>
            <NavButton icon="chevron-forward" label="Próxima semana" onPress={() => setAnchor(addDays(d.date, 7))} />
          </View>
          {d.summary.week_bills && d.summary.week_bills.count > 0 ? (
            <Text style={styles.billsWeek}>
              {`Contas da semana: ${d.summary.week_bills.open} em aberto de ${d.summary.week_bills.count} · ${money(d.summary.week_bills.open_cents)} a pagar${d.summary.week_bills.automatic ? ` · ${d.summary.week_bills.automatic} em débito automático` : ''}`}
            </Text>
          ) : null}
          {d.week.map((day) => {
            const events = d.week_events.filter((e) => e.starts_at.slice(0, 10) === day.date && e.status !== 'cancelled');
            const bills = (d.bills ?? []).filter((b) => b.due_on === day.date);
            const maintenances = (d.maintenances ?? []).filter((m) => m.planned_on === day.date);
            const tone = stripTone(day, d.today, late);
            return (
              <Card
                key={day.date}
                onPress={() => router.navigate({ pathname: '/', params: { date: day.date } })}
                accessibilityLabel={`${longDay(day.date)}, ${events.length} compromissos`}
                style={[day.today && styles.today, tone === 'late' && styles.late]}
              >
                <View style={styles.head}>
                  <Text style={[styles.dayTitle, tone === 'late' && { color: colors.danger }]}>
                    {longDay(day.date)}
                    {day.today ? ' · hoje' : ''}
                  </Text>
                  {day.count > 0 ? <Text style={styles.count}>{day.count}</Text> : null}
                </View>
                {events.length === 0 && bills.length === 0 && maintenances.length === 0 ? <Text style={styles.free}>Livre</Text> : null}
                {events.map((e) => {
                  const tone = eventTone(e, d.today);
                  const t = EVENT_TONE[tone];
                  const done = tone === 'done';
                  return (
                    <Pressable
                      key={e.id}
                      onPress={() => void eventActions(api, e, d.today, week.reload)}
                      style={({ pressed }) => [styles.event, { borderLeftColor: t.bar }, pressed && { opacity: 0.7 }]}
                      accessibilityRole="button"
                      accessibilityLabel={`${e.start}, ${e.title}${done ? ', concluída' : tone === 'late' ? ', atrasada' : ''}. Toque para concluir ou adiar`}
                    >
                      <Text style={[styles.time, tone === 'late' && { color: colors.danger }]}>{e.start}</Text>
                      <Text style={[styles.eventTitle, done && styles.done, tone === 'late' && { color: colors.danger }]} numberOfLines={1}>
                        {e.title}
                        {e.condominium ? ` · ${e.condominium}` : ''}
                      </Text>
                      {done ? <Ionicons name="checkmark-circle" size={16} color={colors.success} /> : tone === 'late' ? <Ionicons name="alert-circle" size={16} color={colors.danger} /> : null}
                    </Pressable>
                  );
                })}
                {maintenances.map((m) => {
                  const color = m.done ? colors.success : m.overdue ? colors.danger : colors.warning;
                  return (
                    <View key={`maintenance-${m.id}`} style={[styles.event, { borderLeftColor: color }]} accessible accessibilityLabel={`Manutenção ${m.service} em ${m.condominium}, ${m.status_label}`}>
                      <Ionicons name="construct-outline" size={16} color={color} style={{ width: 44 }} />
                      <Text style={[styles.eventTitle, m.done && styles.done, m.overdue && { color: colors.danger }]} numberOfLines={1}>
                        {m.service} · {m.condominium}
                      </Text>
                      {m.done ? <Ionicons name="checkmark-circle" size={16} color={colors.success} /> : null}
                    </View>
                  );
                })}
                {bills.map((b) => {
                  const tone = billTone(b, d.today);
                  const color = tone === 'paid' ? colors.success : tone === 'late' ? colors.danger : tone === 'auto' ? colors.warning : colors.accent;
                  return (
                    <Pressable
                      key={`bill-${b.id}`}
                      onPress={() => void billActions(api, b, d.today, week.reload)}
                      style={({ pressed }) => [styles.event, { borderLeftColor: color }, pressed && { opacity: 0.7 }]}
                      accessibilityRole="button"
                      accessibilityLabel={`Conta: ${b.description}, ${money(b.amount_cents)}${tone === 'paid' ? ', paga' : tone === 'late' ? ', atrasada' : ''}. Toque para marcar`}
                    >
                      <Ionicons name={b.automatic ? 'repeat-outline' : 'cash-outline'} size={16} color={color} style={{ width: 44 }} />
                      <Text style={[styles.eventTitle, tone === 'paid' && styles.done, tone === 'late' && { color: colors.danger }]} numberOfLines={1}>
                        {b.description} · {money(b.amount_cents)}
                      </Text>
                      {tone === 'paid' ? <Ionicons name="checkmark-circle" size={16} color={colors.success} /> : null}
                    </Pressable>
                  );
                })}
              </Card>
            );
          })}
        </>
      ) : null}
    </Screen>
  );
}

function NavButton({ icon, label, onPress }: { icon: 'chevron-back' | 'chevron-forward'; label: string; onPress(): void }) {
  return (
    <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={label} style={styles.navBtn} hitSlop={6}>
      <Ionicons name={icon} size={20} color={colors.brandStrong} />
    </Pressable>
  );
}

const styles = StyleSheet.create({
  nav: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  navBtn: { width: 44, height: 44, borderRadius: 22, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, alignItems: 'center', justifyContent: 'center' },
  navToday: { paddingHorizontal: space[4], paddingVertical: space[2], borderRadius: radius.pill, backgroundColor: colors.brandSoft },
  navTodayText: { fontFamily: fonts.semibold, color: colors.brandStrong },
  today: { borderColor: colors.brand, borderWidth: 1.5 },
  late: { borderColor: colors.danger, backgroundColor: colors.dangerSoft },
  head: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: space[1] },
  dayTitle: { fontFamily: fonts.semibold, fontSize: 15, color: colors.text },
  count: { fontFamily: fonts.bold, fontSize: 13, color: colors.brandStrong, backgroundColor: colors.brandSoft, paddingHorizontal: space[2], paddingVertical: 2, borderRadius: radius.pill, overflow: 'hidden' },
  free: { fontFamily: fonts.regular, fontSize: 13, color: colors.faint },
  event: { flexDirection: 'row', alignItems: 'center', gap: space[2], minHeight: 40, paddingVertical: 6, paddingLeft: space[2], borderLeftWidth: 3, borderRadius: 4, marginVertical: 2 },
  time: { fontFamily: fonts.semibold, fontSize: 13, color: colors.brandStrong, width: 44 },
  eventTitle: { flex: 1, fontFamily: fonts.regular, fontSize: 14, color: colors.text },
  done: { color: colors.muted, textDecorationLine: 'line-through' },
  billsWeek: { fontFamily: fonts.semibold, fontSize: 13, color: colors.text },
});
