import Ionicons from '@expo/vector-icons/Ionicons';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useAuth } from '../../src/auth/AuthContext';
import { usePerson } from '../../src/auth/PersonContext';
import { addDays, eventTone, longDay, overdueItems, stripTone, weekRange } from '../../src/lib/day';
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
 * Desenho de 07/12 (ADR 0794): setas ao lado do título, barras dos dias, data grande à esquerda e dias livres numa linha.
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

  const max = d ? Math.max(1, ...d.week.map((w) => w.count)) : 1;
  const weekDays = d
    ? d.week.map((day) => {
        const events = d.week_events.filter((e) => e.starts_at.slice(0, 10) === day.date && e.status !== 'cancelled');
        const bills = (d.bills ?? []).filter((b) => b.due_on === day.date);
        const maintenances = (d.maintenances ?? []).filter((m) => m.planned_on === day.date);
        return { day, events, bills, maintenances, free: day.count === 0 && events.length === 0 && bills.length === 0 && maintenances.length === 0 };
      })
    : [];
  // Dias livres seguidos viram uma linha só (ADR 0794).
  const blocks: ({ kind: 'day'; item: (typeof weekDays)[number] } | { kind: 'free'; days: (typeof weekDays)[number]['day'][] })[] = [];
  for (const item of weekDays) {
    const last = blocks[blocks.length - 1];
    if (item.free && !item.day.today && last?.kind === 'free') last.days.push(item.day);
    else if (item.free && !item.day.today) blocks.push({ kind: 'free', days: [item.day] });
    else blocks.push({ kind: 'day', item });
  }

  return (
    <Screen
      tab
      title="Semana"
      eyebrow={first && last ? weekRange(first, last) : undefined}
      subtitle={personId && d ? `Dia de ${d.person.name}` : undefined}
      refreshing={week.refreshing}
      onRefresh={week.reload}
      right={
        d ? (
          <View style={styles.nav}>
            <NavButton icon="chevron-back" label="Semana anterior" onPress={() => setAnchor(addDays(d.date, -7))} />
            <NavButton icon="chevron-forward" label="Próxima semana" onPress={() => setAnchor(addDays(d.date, 7))} />
          </View>
        ) : null
      }
    >
      {week.error && !d ? <ErrorBox error={week.error} onRetry={week.reload} /> : null}
      {d ? <OfflineBanner staleAt={staleAt} waiting={outbox.waiting} noun={["ação guardada", "ações guardadas"]} /> : null}
      {d ? (
        <>
          {anchor ? (
            <Pressable onPress={() => setAnchor(undefined)} accessibilityRole="button" style={styles.navToday}>
              <Ionicons name="return-up-back" size={15} color={colors.brandStrong} />
              <Text style={styles.navTodayText}>Voltar para esta semana</Text>
            </Pressable>
          ) : null}

          {/* Barras: de longe, os dias cheios e os livres (ADR 0794). Tocar abre o dia em Hoje. */}
          <Card style={styles.chart}>
            <View style={styles.bars}>
              {d.week.map((day) => {
                const tone = stripTone(day, d.today, late);
                return (
                  <Pressable
                    key={day.date}
                    onPress={() => router.navigate({ pathname: '/', params: { date: day.date } })}
                    accessibilityRole="button"
                    accessibilityLabel={`${longDay(day.date)}, ${day.count} itens`}
                    style={styles.barCol}
                  >
                    <Text style={[styles.barCount, !day.count && { color: 'transparent' }]}>{day.count}</Text>
                    <View
                      style={[
                        styles.bar,
                        { height: day.count ? 8 + Math.round((day.count / max) * 40) : 3 },
                        { backgroundColor: tone === 'late' ? colors.danger : day.today ? colors.brand : day.count ? '#b9cbe2' : colors.border },
                      ]}
                    />
                    <Text style={[styles.barDay, day.today && styles.barDayToday, tone === 'late' && { color: colors.danger }]} numberOfLines={1}>
                      {day.weekday} {day.day}
                    </Text>
                  </Pressable>
                );
              })}
            </View>
            {d.summary.week_bills && d.summary.week_bills.count > 0 ? (
              <View style={styles.billsWeek}>
                <Ionicons name="cash-outline" size={15} color={colors.brandStrong} />
                <Text style={styles.billsWeekText} numberOfLines={2}>
                  <Text style={{ fontFamily: fonts.semibold, color: colors.text }}>
                    {`${d.summary.week_bills.open} ${d.summary.week_bills.open === 1 ? 'conta' : 'contas'} em aberto · ${money(d.summary.week_bills.open_cents)}`}
                  </Text>
                  {d.summary.week_bills.automatic ? ` · ${d.summary.week_bills.automatic} em débito` : ''}
                </Text>
              </View>
            ) : null}
          </Card>

          {blocks.map((block) => {
            if (block.kind === 'free') {
              const names = block.days.map((x) => `${x.weekday.toLowerCase()} ${x.day}`);
              const text = names.length === 1 ? `${names[0]} livre` : `${names.slice(0, -1).join(', ')} e ${names[names.length - 1]} livres`;
              return (
                <Pressable key={block.days[0]!.date} onPress={() => router.navigate({ pathname: '/', params: { date: block.days[0]!.date } })} accessibilityRole="button" style={styles.freeRow}>
                  <Text style={styles.freeText}>{text.charAt(0).toUpperCase() + text.slice(1)}</Text>
                </Pressable>
              );
            }
            const { day, events, bills, maintenances } = block.item;
            const tone = stripTone(day, d.today, late);
            const parts = [events.length ? `${events.length} ${events.length === 1 ? 'compromisso' : 'compromissos'}` : null, bills.length ? `${bills.length} ${bills.length === 1 ? 'conta' : 'contas'}` : null, maintenances.length ? `${maintenances.length} ${maintenances.length === 1 ? 'manutenção' : 'manutenções'}` : null].filter(Boolean);
            return (
              <View key={day.date} style={styles.dayRow}>
                <View style={styles.dateBlock}>
                  <Text style={[styles.dateWeek, day.today && { color: colors.brand }, tone === 'late' && { color: colors.danger }]}>{day.weekday}</Text>
                  <Text style={[styles.dateNum, day.today && { color: colors.brand }, tone === 'late' && { color: colors.danger }]}>{day.day}</Text>
                  {day.today ? <Text style={styles.todayTag}>hoje</Text> : null}
                </View>
                <Card
                  onPress={() => router.navigate({ pathname: '/', params: { date: day.date } })}
                  accessibilityLabel={`${longDay(day.date)}, ${events.length} compromissos`}
                  style={[styles.dayCard, day.today && styles.today, tone === 'late' && styles.late]}
                >
                  <Text style={styles.dayMeta}>{parts.length ? parts.join(' · ') : day.count > 0 ? `${day.count} ${day.count === 1 ? 'item' : 'itens'} no dia · toque para ver` : 'Livre'}</Text>
                  {events.map((e) => {
                    const t = eventTone(e, d.today);
                    const done = t === 'done';
                    return (
                      <Pressable
                        key={e.id}
                        onPress={() => void eventActions(api, e, d.today, week.reload)}
                        style={({ pressed }) => [styles.event, pressed && { opacity: 0.7 }]}
                        accessibilityRole="button"
                        accessibilityLabel={`${e.start}, ${e.title}${done ? ', concluída' : t === 'late' ? ', atrasada' : ''}. Toque para concluir ou adiar`}
                      >
                        <Text style={[styles.time, done && { color: colors.faint }, t === 'late' && { color: colors.danger }]}>{e.start}</Text>
                        <View style={[styles.typeDot, { backgroundColor: EVENT_TONE[t].bar }]} />
                        <Text style={[styles.eventTitle, done && styles.done, t === 'late' && { color: colors.danger }]} numberOfLines={1}>
                          {e.title}
                          {e.condominium ? <Text style={styles.eventCond}> · {e.condominium}</Text> : null}
                        </Text>
                        {done ? <Ionicons name="checkmark-circle" size={16} color={colors.success} /> : t === 'late' ? <Ionicons name="alert-circle" size={16} color={colors.danger} /> : null}
                      </Pressable>
                    );
                  })}
                  {maintenances.map((m) => {
                    const color = m.done ? colors.success : m.overdue ? colors.danger : colors.warning;
                    return (
                      <View key={`maintenance-${m.id}`} style={styles.event} accessible accessibilityLabel={`Manutenção ${m.service} em ${m.condominium}, ${m.status_label}`}>
                        <Ionicons name="construct-outline" size={15} color={color} style={styles.iconCol} />
                        <Text style={[styles.eventTitle, m.done && styles.done, m.overdue && { color: colors.danger }]} numberOfLines={1}>
                          {m.service}
                          <Text style={styles.eventCond}> · {m.condominium}</Text>
                        </Text>
                        {m.done ? <Ionicons name="checkmark-circle" size={16} color={colors.success} /> : null}
                      </View>
                    );
                  })}
                  {bills.map((b) => {
                    const tone = billTone(b, d.today);
                    const color = tone === 'paid' ? colors.success : tone === 'late' ? colors.danger : tone === 'auto' ? colors.warning : colors.brandStrong;
                    return (
                      <Pressable
                        key={`bill-${b.id}`}
                        onPress={() => void billActions(api, b, d.today, week.reload)}
                        style={({ pressed }) => [styles.event, pressed && { opacity: 0.7 }]}
                        accessibilityRole="button"
                        accessibilityLabel={`Conta: ${b.description}, ${money(b.amount_cents)}${tone === 'paid' ? ', paga' : tone === 'late' ? ', atrasada' : ''}. Toque para marcar`}
                      >
                        <Ionicons name={b.automatic ? 'repeat-outline' : 'cash-outline'} size={15} color={color} style={styles.iconCol} />
                        <Text style={[styles.eventTitle, tone === 'paid' && styles.done, tone === 'late' && { color: colors.danger }]} numberOfLines={1}>
                          {b.description}
                        </Text>
                        <Text style={[styles.billValue, tone === 'paid' && { color: colors.success }]}>{money(b.amount_cents)}</Text>
                      </Pressable>
                    );
                  })}
                </Card>
              </View>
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
  nav: { flexDirection: 'row', gap: space[2] },
  navBtn: { width: 40, height: 40, borderRadius: 20, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, alignItems: 'center', justifyContent: 'center' },
  navToday: { alignSelf: 'flex-start', flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: space[3], paddingVertical: space[2], borderRadius: radius.pill, backgroundColor: colors.brandSoft },
  navTodayText: { fontFamily: fonts.semibold, color: colors.brandStrong },
  chart: { paddingHorizontal: 10, paddingTop: 12, paddingBottom: 10 },
  bars: { flexDirection: 'row', justifyContent: 'space-between' },
  barCol: { flex: 1, alignItems: 'center', justifyContent: 'flex-end', height: 86, gap: 3 },
  barCount: { fontFamily: fonts.bold, fontSize: 10.5, color: colors.muted },
  bar: { width: 22, borderRadius: 6 },
  barDay: { fontFamily: fonts.medium, fontSize: 10.5, color: colors.muted, marginTop: 2 },
  barDayToday: { fontFamily: fonts.bold, color: colors.brand },
  billsWeek: { flexDirection: 'row', alignItems: 'center', gap: 6, marginTop: 10, paddingTop: 9, borderTopWidth: 1, borderTopColor: colors.surfaceMuted },
  billsWeekText: { flex: 1, fontFamily: fonts.regular, fontSize: 12.5, color: colors.muted },
  dayRow: { flexDirection: 'row', gap: space[3] },
  dateBlock: { width: 44, alignItems: 'center', paddingTop: space[2] },
  dateWeek: { fontFamily: fonts.semibold, fontSize: 11.5, color: colors.muted },
  dateNum: { fontFamily: fonts.bold, fontSize: 22, color: colors.text },
  todayTag: { fontFamily: fonts.bold, fontSize: 10, color: colors.onBrand, backgroundColor: colors.brand, borderRadius: radius.pill, paddingHorizontal: 7, paddingVertical: 1, overflow: 'hidden' },
  dayCard: { flex: 1, minWidth: 0, paddingVertical: 8, paddingHorizontal: 12 },
  today: { borderColor: colors.brand, borderWidth: 1.5 },
  late: { borderColor: colors.danger, backgroundColor: colors.dangerSoft },
  dayMeta: { fontFamily: fonts.regular, fontSize: 12, color: colors.muted, paddingBottom: 4 },
  freeRow: { marginLeft: 56, borderWidth: 1, borderStyle: 'dashed', borderColor: colors.border, backgroundColor: colors.surface, borderRadius: 12, paddingVertical: 10, paddingHorizontal: 12 },
  freeText: { fontFamily: fonts.medium, fontSize: 13, color: colors.muted },
  event: { flexDirection: 'row', alignItems: 'center', gap: space[2], minHeight: 38, paddingVertical: 6, borderTopWidth: 1, borderTopColor: colors.surfaceMuted },
  time: { fontFamily: fonts.bold, fontSize: 13, color: colors.text, width: 40 },
  typeDot: { width: 8, height: 8, borderRadius: 4 },
  iconCol: { width: 56, textAlign: 'center' },
  eventTitle: { flex: 1, fontFamily: fonts.regular, fontSize: 13.5, color: colors.text },
  eventCond: { color: colors.muted },
  billValue: { fontFamily: fonts.semibold, fontSize: 13, color: colors.text },
  done: { color: colors.muted, textDecorationLine: 'line-through' },
});
