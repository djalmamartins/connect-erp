import Ionicons from '@expo/vector-icons/Ionicons';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { ApiError } from '../../src/api/client';
import type { Bill, Day, DayEvent, OverdueItem, Routine, Ticket } from '../../src/api/team';
import { billActions, billSubtitle, billTone } from '../../src/lib/bills';
import { routineActions } from '../../src/lib/routines';
import { money } from '../../src/lib/format';
import { useAuth } from '../../src/auth/AuthContext';
import { usePerson } from '../../src/auth/PersonContext';
import { dayProgress, eventTone, type EventTone, KIND_LABEL, lateLabel, longDay, overdueItems, relativeDay, shortDay, stripTone } from '../../src/lib/day';
import { syncReminders } from '../../src/lib/notify';
import { openInSac } from '../../src/lib/sac';
import { eventActions } from '../../src/lib/eventActions';
import { useDay } from '../../src/lib/useDay';
import { useResource } from '../../src/lib/useResource';
import { colors, fonts, radius, space } from '../../src/theme';
import { EVENT_TONE as TONE } from '../../src/ui/tones';
import { dialog } from '../../src/ui/Dialog';
import { OfflineBanner } from '../../src/ui/OfflineBanner';
import { PersonAvatar } from '../../src/ui/PersonAvatar';
import { Body, Card, Empty, ErrorBox, IconRow, Loading, Screen, SectionTitle } from '../../src/ui/kit';
import { dayWithPending, SAVED_TOAST, useOfflineApi, wasSaved } from '../../src/lib/meuDiaOffline';
import { useOutbox } from '../../src/lib/OutboxContext';

/**
 * Hoje: o dia de trabalho, igual à tela /meu-dia do ERP.
 * O que ficou para trás aparece em vermelho no topo de HOJE e continua aparecendo todo dia até ser fechado
 * (ADR 0658). Os dias passados com pendência ficam vermelhos na faixa de dias.
 */
export default function Today() {
  const { me } = useAuth();
  // Concluir, adiar e rotina passam pela caixa de saída: sem internet ficam guardados no celular (ADR 0791).
  const api = useOfflineApi();
  const outbox = useOutbox();
  const { person } = usePerson();
  const params = useLocalSearchParams<{ date?: string }>();
  const [date, setDate] = useState<string | undefined>(typeof params.date === 'string' ? params.date : undefined);
  useEffect(() => {
    if (typeof params.date === 'string') setDate(params.date);
  }, [params.date]);

  const personId = person && person.id !== me?.id ? person.id : null;
  // Sem internet, mostra a última cópia deste dia guardada no aparelho (ADR 0669).
  const { day, staleAt } = useDay(date, personId);

  // Uma ação guardada chegou ao ERP: atualiza o dia.
  const waitingBefore = useRef(outbox.waiting);
  useEffect(() => {
    if (outbox.waiting < waitingBefore.current) void day.reload();
    waitingBefore.current = outbox.waiting;
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [outbox.waiting]);

  // Ao voltar para a aba (por exemplo, depois de criar uma tarefa), atualiza.
  useFocusEffect(
    useCallback(() => {
      void day.reload();
      // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []),
  );

  // Os lembretes do aparelho seguem o dia de hoje da própria pessoa.
  useEffect(() => {
    const d = day.data;
    if (d && personId === null && d.date === d.today) void syncReminders(d);
  }, [day.data, personId]);

  if (day.loading && !day.data) return <Loading />;
  const d = day.data ? dayWithPending(day.data, outbox.state.items) : null;
  const isToday = !!d && d.date === d.today;
  const title = d ? relativeDay(d.date, d.today) : 'Hoje';

  /** Concluir, cancelar, reabrir ou adiar (o mesmo menu da Semana). */
  async function changeStatus(event: DayEvent) {
    await eventActions(api, event, d?.today ?? event.starts_at.slice(0, 10), day.reload);
  }

  /** Conta a pagar (ADR 0706): Paguei, Caiu ou Não caiu. */
  async function openBill(bill: Bill) {
    await billActions(api, bill, d?.today ?? bill.due_on, day.reload);
  }

  /** Rotina automática (ADR 0758): Feito quando é da pessoa e o sistema não vê sozinho. */
  async function openRoutine(routine: Routine) {
    await routineActions(api, routine, day.reload);
  }

  async function openLate(item: OverdueItem) {
    if (item.kind === 'routine') {
      await routineActions(api, { ...item, mode: 'own' }, day.reload);
      return;
    }
    if (item.kind === 'bill') {
      await billActions(
        api,
        { id: item.id, description: item.title, condominium: item.condominium ?? '', amount_cents: item.amount_cents ?? 0, due_on: item.due_on, automatic: !!item.automatic, bank_account_id: item.bank_account_id ?? null, payment_label: item.payment_label ?? null },
        d?.today ?? item.due_on,
        day.reload,
      );
      return;
    }
    if (item.kind === 'event' && d) {
      const event = [...d.week_events, ...d.events].find((e) => e.id === item.id);
      if (event) return changeStatus(event);
      const ok = await dialog.confirm({ title: item.title, message: `${lateLabel(item.days_late)}. Marcar como concluída?`, confirm: 'Concluir', tone: 'info', undo: true });
      if (ok) {
        try {
          const r = await api.setStatus(item.id, 'completed');
          dialog.toast(wasSaved(r) ? SAVED_TOAST : 'Concluída');
          await day.reload();
        } catch (e) {
          await dialog.notice({ title: 'Não deu certo', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
        }
      }
      return;
    }
    if (item.kind === 'ticket' || item.ticket_id) {
      const choice = await dialog.choose({
        title: item.title,
        message: `${item.protocol ? `Chamado ${item.protocol}. ` : ''}${lateLabel(item.days_late)}. O chamado fecha no SAC; aqui você pode marcar um horário para atender.`,
        options: [
          { label: 'Abrir no app do SAC', icon: 'chatbubbles-outline' },
          { label: 'Marcar horário para atender', icon: 'time-outline' },
        ],
      });
      if (choice === 0) await openInSac(item.ticket_id ?? item.id);
      if (choice === 1) schedule({ id: item.ticket_id ?? item.id, subject: item.title } as Ticket);
      return;
    }
    await dialog.notice({ title: item.title, message: `${KIND_LABEL[item.kind]} · ${lateLabel(item.days_late)}. Resolva pelo ERP; quando fechar, sai daqui sozinho.` });
  }

  async function openTicket(ticket: Ticket) {
    const choice = await dialog.choose({
      title: ticket.subject,
      message: [ticket.protocol, ticket.status_label, ticket.condominium].filter(Boolean).join(' · '),
      options: [
        { label: 'Abrir no app do SAC', icon: 'chatbubbles-outline' },
        { label: 'Marcar horário para atender', icon: 'time-outline' },
      ],
    });
    if (choice === 0) await openInSac(ticket.id);
    if (choice === 1) schedule(ticket);
  }

  function schedule(ticket: Pick<Ticket, 'id' | 'subject'>) {
    router.navigate({ pathname: '/nova', params: { ticket_id: String(ticket.id), title: ticket.subject, type: 'support', for: personId ? String(personId) : '' } });
  }

  return (
    <Screen
      tab
      title={title}
      eyebrow={d ? longDay(d.date) : undefined}
      subtitle={personId && d ? `Dia de ${d.person.name}` : undefined}
      refreshing={day.refreshing}
      onRefresh={day.reload}
      right={
        d && !isToday ? (
          <Pressable onPress={() => setDate(d.today)} style={styles.todayBtn} accessibilityRole="button" accessibilityLabel="Voltar para hoje">
            <Text style={styles.todayText}>Hoje</Text>
          </Pressable>
        ) : null
      }
    >
      {day.error && !d ? <ErrorBox error={day.error} onRetry={day.reload} /> : null}
      {d ? <OfflineBanner staleAt={staleAt} waiting={outbox.waiting} noun={["ação guardada", "ações guardadas"]} /> : null}
      {d ? <DayBody d={d} isToday={isToday} onPick={setDate} onEvent={changeStatus} onLate={openLate} onSchedule={openTicket} onBill={openBill} onRoutine={openRoutine} /> : null}
    </Screen>
  );
}

function DayBody({
  d,
  isToday,
  onPick,
  onEvent,
  onLate,
  onBill,
  onSchedule,
  onRoutine,
}: {
  d: Day;
  isToday: boolean;
  onPick(date: string): void;
  onEvent(e: DayEvent): void;
  onLate(i: OverdueItem): void;
  onBill(b: Bill): void;
  onSchedule(t: Ticket): void;
  onRoutine(r: Routine): void;
}) {
  const late = overdueItems(d);
  const events = d.events.filter((e) => e.status !== 'cancelled');
  return (
    <>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.strip}>
        {d.strip.map((s) => {
          const tone = stripTone(s, d.today, late);
          return (
            <Pressable
              key={s.date}
              onPress={() => onPick(s.date)}
              accessibilityRole="button"
              accessibilityLabel={`${shortDay(s.date)}${s.count ? `, ${s.count} itens` : ''}${tone === 'late' ? ', com tarefa atrasada' : ''}`}
              accessibilityState={{ selected: s.selected }}
              style={[styles.dayChip, s.selected && styles.dayChipOn, tone === 'late' && !s.selected && styles.dayChipLate]}
            >
              <Text style={[styles.dayWeek, s.selected && styles.onBrand, tone === 'late' && !s.selected && styles.lateInk]}>{s.weekday}</Text>
              <Text style={[styles.dayNum, s.selected && styles.onBrand, tone === 'late' && !s.selected && styles.lateInk]}>{s.day}</Text>
              <View style={[styles.dot, { backgroundColor: tone === 'late' ? colors.danger : tone === 'busy' ? (s.selected ? colors.onBrand : colors.brand) : 'transparent' }]} />
              {s.today ? <Text style={[styles.todayMark, s.selected && styles.onBrand]}>hoje</Text> : null}
            </Pressable>
          );
        })}
      </ScrollView>

      {isToday && late.length > 0 ? (
        <View style={styles.lateBox} accessibilityRole="summary">
          <View style={styles.lateHead}>
            <Ionicons name="alert-circle" size={22} color={colors.danger} />
            <Text style={styles.lateTitle}>
              {late.length === 1 ? '1 tarefa atrasada' : `${late.length} tarefas atrasadas`}
            </Text>
          </View>
          <Body style={styles.lateHint}>Ficaram para trás e continuam aqui todo dia até serem fechadas.</Body>
          {late.map((item) => (
            <Pressable key={item.key ?? `${item.kind}-${item.id}`} onPress={() => onLate(item)} style={({ pressed }) => [styles.lateCard, pressed && { opacity: 0.7 }]} accessibilityRole="button"
              accessibilityLabel={`${item.title}. ${lateLabel(item.days_late)}${item.responsible ? `. ${item.responsible.role}: ${item.responsible.name}` : ''}`}>
              <View style={styles.lateTop}>
                <View style={{ flex: 1, gap: 2 }}>
                  <Text style={styles.lateItem} numberOfLines={2}>
                    {item.title}
                  </Text>
                  <Text style={styles.lateMeta}>
                    {KIND_LABEL[item.kind]} · {lateLabel(item.days_late)} (era para {shortDay(item.due_on)}){item.condominium ? ` · ${item.condominium}` : ''}
                  </Text>
                </View>
                {item.responsible ? <PersonAvatar name={item.responsible.name} photo={item.responsible.photo} size={32} /> : null}
              </View>
              {/* Desenho B (ADR 0772): quem está com o item na linha tracejada de baixo. */}
              <View style={styles.lateFoot}>
                <Text style={styles.lateOwner} numberOfLines={1}>
                  {item.responsible ? `${item.responsible.role}: ${item.responsible.name}` : ''}
                </Text>
                <Ionicons name="chevron-forward" size={18} color={colors.danger} />
              </View>
            </Pressable>
          ))}
        </View>
      ) : null}

      {isToday ? <Progress d={d} late={late.length} /> : null}

      <View style={styles.stats}>
        <Stat label="Compromissos" value={d.summary.commitments} />
        <Stat label="Feitos" value={d.summary.done} />
        <Stat label="Para agendar" value={d.summary.to_schedule} />
        <Stat label="Atrasadas" value={late.length} danger={late.length > 0} />
      </View>

      <SectionTitle>Agenda do dia</SectionTitle>
      {events.length === 0 ? <Empty text="Nada marcado para este dia." /> : null}
      {events.map((e) => (
        <EventCard key={e.id} e={e} tone={eventTone(e, d.today)} onPress={() => onEvent(e)} />
      ))}

      <Bills d={d} onBill={onBill} />

      {d.day_routines && d.day_routines.length > 0 ? (
        <>
          <SectionTitle>Rotinas {isToday ? 'de hoje' : 'do dia'}</SectionTitle>
          {d.day_routines.map((r) => (
            <IconRow
              key={`routine-${r.key}`}
              icon={r.done ? 'checkmark-circle-outline' : r.mode === 'own' ? 'list-outline' : 'eye-outline'}
              tint={r.done ? colors.success : r.overdue ? colors.danger : r.mode === 'own' ? colors.brand : colors.info}
              bg={r.done ? colors.surfaceMuted : r.overdue ? colors.dangerSoft : r.mode === 'own' ? colors.brandSoft : colors.infoSoft}
              title={r.condominium ? `${r.title} · ${r.condominium}` : r.title}
              subtitle={[r.mode !== 'own' ? 'Acompanhar' : r.area_label, r.detail, r.done ? 'Feito' : r.overdue ? `Atrasada desde ${shortDay(r.due_on)}` : `Prazo ${shortDay(r.due_on)}`].filter(Boolean).join(' · ')}
              onPress={() => onRoutine(r)}
              accessibilityLabel={`Rotina ${r.title}${r.condominium ? ` em ${r.condominium}` : ''}${r.mode !== 'own' ? ', para acompanhar' : ''}`}
            />
          ))}
        </>
      ) : null}

      {isToday && d.team_late && d.team_late.length > 0 ? (
        <>
          <SectionTitle>Ficou para trás na equipe</SectionTitle>
          {d.team_late.map((p) => (
            <IconRow
              key={`team-late-${p.person_id}`}
              icon="people-outline"
              tint={colors.danger}
              bg={colors.dangerSoft}
              title={`${p.name} · ${p.count === 1 ? '1 atrasada' : `${p.count} atrasadas`}`}
              subtitle={p.items.map((i) => i.title).join(' · ')}
              accessibilityLabel={`${p.name}, ${p.count} tarefas atrasadas desde ${shortDay(p.oldest)}`}
            />
          ))}
        </>
      ) : null}

      {d.day_deadlines.length > 0 ? (
        <>
          <SectionTitle>Prazos de chamados neste dia</SectionTitle>
          {d.day_deadlines.map((t) => (
            <TicketRow key={t.id} t={t} onPress={() => onSchedule(t)} />
          ))}
        </>
      ) : null}

      {d.day_maintenances && d.day_maintenances.length > 0 ? (
        <>
          <SectionTitle>Manutenções</SectionTitle>
          {d.day_maintenances.map((m) => (
            <IconRow
              key={`maintenance-${m.id}`}
              icon={m.done ? 'checkmark-circle-outline' : 'construct-outline'}
              tint={m.done ? colors.success : m.overdue ? colors.danger : colors.warning}
              bg={m.done ? colors.surfaceMuted : m.overdue ? colors.dangerSoft : colors.warningSoft}
              title={`${m.service} · ${m.condominium}`}
              subtitle={[m.status_label, m.frequency_label, m.supplier, m.shift_label].filter(Boolean).join(' · ')}
              onPress={() => void dialog.notice({ title: m.service, message: `${m.condominium} · ${m.status_label}. A manutenção é concluída no ERP, em Manutenções; quando concluir, sai daqui sozinha.` })}
              accessibilityLabel={`Manutenção ${m.service} em ${m.condominium}, ${m.status_label}`}
            />
          ))}
        </>
      ) : null}

      {d.day_visits.length > 0 ? (
        <>
          <SectionTitle>Vistorias</SectionTitle>
          {d.day_visits.map((v) => (
            <IconRow
              key={v.plan_id}
              icon="clipboard-outline"
              tint={v.overdue ? colors.danger : colors.info}
              bg={v.overdue ? colors.dangerSoft : colors.infoSoft}
              title={`${v.template} · ${v.condominium}`}
              subtitle={[v.frequency_label, v.overdue ? `Vencida desde ${shortDay(v.due_on)}` : null, v.address].filter(Boolean).join(' · ')}
              onPress={() => router.push({ pathname: '/visita/[id]', params: { id: String(v.condominium_id), template: v.template, template_id: v.template_id ? String(v.template_id) : '', open: v.open_inspection_id ? String(v.open_inspection_id) : '' } })}
              accessibilityLabel={`${v.template} em ${v.condominium}. Toque para ver o painel da visita`}
            />
          ))}
        </>
      ) : null}

      {isToday ? (
        <IconRow
          icon="business-outline"
          tint={colors.sidebar}
          bg={colors.surfaceMuted}
          title="Visitas da quinzena"
          subtitle="Todos os prédios: o que já foi visitado e o que falta"
          onPress={() => router.push('/visitas')}
          accessibilityLabel="Visitas da quinzena. Toque para ver todos os prédios"
        />
      ) : null}

      {isToday ? (
        <>
          <SectionTitle>Para agendar</SectionTitle>
          {d.to_schedule.length === 0 ? <Empty text="Nenhum chamado esperando horário." /> : null}
          {d.to_schedule.map((t) => (
            <TicketRow key={t.id} t={t} onPress={() => onSchedule(t)} />
          ))}
          {d.waiting.length > 0 ? (
            <>
              <SectionTitle>Aguardando o cliente</SectionTitle>
              {d.waiting.map((t) => (
                <TicketRow key={t.id} t={t} onPress={() => void openInSac(t.id)} />
              ))}
            </>
          ) : null}
          {d.unassigned && d.unassigned.length > 0 ? (
            <>
              <SectionTitle>Chamados do SAC sem responsável</SectionTitle>
              {d.unassigned.map((t) => (
                <TicketRow key={t.id} t={t} onPress={() => void openInSac(t.id)} />
              ))}
            </>
          ) : null}
          {d.deadlines.length > 0 ? (
            <>
              <SectionTitle>Vencimentos dos condomínios</SectionTitle>
              {d.deadlines.slice(0, 10).map((x) => (
                <IconRow key={x.id} icon="document-text-outline" tint={x.days < 0 ? colors.danger : colors.warning} bg={x.days < 0 ? colors.dangerSoft : colors.warningSoft} title={x.title} subtitle={[x.label, x.condominium].filter(Boolean).join(' · ')} />
              ))}
            </>
          ) : null}
        </>
      ) : null}
    </>
  );
}

/** Contas a pagar do dia, com o resumo da semana de segunda a domingo (ADR 0706). */
function Bills({ d, onBill }: { d: Day; onBill(b: Bill): void }) {
  const week = d.summary.week_bills;
  const bills = d.day_bills ?? [];
  if (bills.length === 0 && (!week || week.count === 0)) return null;
  const tint = { paid: colors.success, late: colors.danger, auto: colors.warning, open: colors.brandStrong } as const;
  const bg = { paid: colors.successSoft, late: colors.dangerSoft, auto: colors.warningSoft, open: colors.brandSoft } as const;
  return (
    <>
      <SectionTitle>Contas a pagar</SectionTitle>
      {week && week.count > 0 ? (
        <Body style={styles.billsWeek}>
          {`Semana: ${week.open} em aberto de ${week.count} · ${money(week.open_cents)}${week.automatic ? ` · ${week.automatic} em débito automático` : ''}`}
        </Body>
      ) : null}
      {bills.length === 0 ? <Empty text="Nenhuma conta vence neste dia." /> : null}
      {bills.map((b) => {
        const tone = billTone(b, d.today);
        return (
          <IconRow
            key={b.id}
            icon={tone === 'paid' ? 'checkmark-circle' : b.automatic ? 'repeat-outline' : 'cash-outline'}
            tint={tint[tone]}
            bg={bg[tone]}
            title={`${b.description} · ${money(b.amount_cents)}`}
            subtitle={billSubtitle(b, d.today)}
            onPress={() => onBill(b)}
            accessibilityLabel={`${b.description}, ${money(b.amount_cents)}. ${billSubtitle(b, d.today)}. Toque para marcar`}
          />
        );
      })}
    </>
  );
}

/** Topo verde-escuro de Hoje: N de M feitos, barra dourada, atrasadas e o próximo compromisso. */
function Progress({ d, late }: { d: Day; late: number }) {
  const now = new Date();
  const hhmm = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
  const p = dayProgress(d, late, hhmm);
  if (p.total === 0 && late === 0) return null;
  return (
    <View style={styles.progress} accessibilityRole="summary" accessibilityLabel={`${p.done} de ${p.total} feitos, ${late} atrasadas`}>
      <View style={styles.progressHead}>
        <Text style={styles.progressTitle}>
          {p.done} de {p.total} {p.total === 1 ? 'feito' : 'feitos'}
        </Text>
        {late > 0 ? <Text style={styles.progressLate}>{late === 1 ? '1 atrasada' : `${late} atrasadas`}</Text> : null}
      </View>
      <View style={styles.track}>
        <View style={[styles.fill, { width: `${p.percent}%` }]} />
      </View>
      <Text style={styles.progressNext} numberOfLines={1}>
        {p.next ? `Próximo: ${p.next.start} · ${p.next.title}` : p.total > 0 && p.done === p.total ? 'Tudo feito por hoje.' : 'Nenhum compromisso pela frente hoje.'}
      </Text>
    </View>
  );
}


/** Compromisso com a hora à esquerda e a borda colorida pelo tipo (verde feito, vermelho atrasado). */
function EventCard({ e, tone, onPress }: { e: DayEvent; tone: EventTone; onPress: () => void }) {
  const t = TONE[tone];
  const done = tone === 'done';
  const icon = done ? 'checkmark-circle' : tone === 'late' ? 'alert-circle' : e.type === 'support' ? 'chatbubbles-outline' : e.type === 'deadline' ? 'flag-outline' : e.type === 'task' ? 'checkbox-outline' : e.type === 'visit' ? 'business-outline' : 'people-outline';
  return (
    <Pressable
      onPress={onPress}
      style={({ pressed }) => [styles.event, { borderLeftColor: t.bar }, pressed && { opacity: 0.75 }]}
      accessibilityRole="button"
      accessibilityLabel={`${e.start}, ${e.title}${done ? ', concluída' : tone === 'late' ? ', atrasada' : ''}. Toque para concluir ou cancelar`}
    >
      <View style={styles.eventTime}>
        <Text style={[styles.eventStart, done && styles.eventDoneText]}>{e.start}</Text>
        {e.end ? <Text style={styles.eventEnd}>{e.end}</Text> : null}
      </View>
      <View style={{ flex: 1, gap: 2 }}>
        <Text style={[styles.eventTitle, done && styles.eventDoneText]} numberOfLines={2}>
          {e.title}
        </Text>
        <Text style={[styles.eventMeta, tone === 'late' && { color: colors.danger }]} numberOfLines={2}>
          {[e.type_label, e.repeat_label ? `↻ ${e.repeat_label}` : null, e.shift_label, e.condominium, e.protocol, done ? 'Concluída' : tone === 'late' ? 'Atrasada' : null].filter(Boolean).join(' · ')}
        </Text>
      </View>
      <View style={[styles.eventIcon, { backgroundColor: t.bg }]}>
        <Ionicons name={icon} size={18} color={t.icon} />
      </View>
    </Pressable>
  );
}

function TicketRow({ t, onPress }: { t: Ticket; onPress?: () => void }) {
  const red = t.overdue || t.priority === 'urgent';
  return (
    <IconRow
      icon="chatbubble-ellipses-outline"
      tint={red ? colors.danger : colors.brandStrong}
      bg={red ? colors.dangerSoft : colors.brandSoft}
      title={t.subject}
      subtitle={[t.protocol, t.tag, t.condominium, t.overdue ? `Prazo passou (${shortDay(t.due_on)})` : t.due_on ? `Prazo ${shortDay(t.due_on)}` : null].filter(Boolean).join(' · ')}
      onPress={onPress}
      accessibilityLabel={onPress ? `${t.subject}. Toque para abrir` : t.subject}
    />
  );
}

function Stat({ label, value, danger }: { label: string; value: number; danger?: boolean }) {
  return (
    <Card style={[styles.stat, danger && { backgroundColor: colors.dangerSoft, borderColor: colors.dangerSoft }]}>
      <Text style={[styles.statValue, danger && { color: colors.danger }]}>{value}</Text>
      <Text style={[styles.statLabel, danger && { color: colors.danger }]}>{label}</Text>
    </Card>
  );
}

const styles = StyleSheet.create({
  billsWeek: { marginBottom: space[2], color: colors.muted },
  strip: { gap: space[2], paddingVertical: space[1] },
  dayChip: { width: 52, paddingVertical: space[2], borderRadius: radius.md, alignItems: 'center', backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, gap: 2 },
  dayChipOn: { backgroundColor: colors.brand, borderColor: colors.brand },
  dayChipLate: { backgroundColor: colors.dangerSoft, borderColor: colors.danger },
  dayWeek: { fontFamily: fonts.medium, fontSize: 12, color: colors.muted, textTransform: 'capitalize' },
  dayNum: { fontFamily: fonts.bold, fontSize: 18, color: colors.text },
  dot: { width: 6, height: 6, borderRadius: 3 },
  todayMark: { fontFamily: fonts.semibold, fontSize: 10, color: colors.brandStrong },
  onBrand: { color: colors.onBrand },
  lateInk: { color: colors.danger },
  lateBox: { backgroundColor: colors.dangerSoft, borderRadius: radius.lg, borderWidth: 1, borderColor: colors.danger, padding: space[4], gap: space[2] },
  lateHead: { flexDirection: 'row', alignItems: 'center', gap: space[2] },
  lateTitle: { fontFamily: fonts.bold, fontSize: 17, color: colors.danger },
  lateHint: { color: colors.danger, fontSize: 13 },
  lateRow: { flexDirection: 'row', alignItems: 'center', gap: space[2], backgroundColor: colors.surface, borderRadius: radius.md, padding: space[3] },
  lateItem: { fontFamily: fonts.semibold, fontSize: 15, color: colors.text },
  lateMeta: { fontFamily: fonts.regular, fontSize: 12.5, color: colors.danger },
  lateCard: { backgroundColor: colors.surface, borderRadius: radius.md, padding: space[3], gap: space[2] },
  lateTop: { flexDirection: 'row', alignItems: 'flex-start', gap: space[2] },
  lateFoot: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', borderTopWidth: 1, borderStyle: 'dashed', borderTopColor: colors.border, paddingTop: space[2] },
  lateOwner: { flex: 1, fontFamily: fonts.medium, fontSize: 12.5, color: colors.muted },
  stats: { flexDirection: 'row', gap: space[2] },
  stat: { flex: 1, alignItems: 'center', paddingVertical: space[3], paddingHorizontal: space[1] },
  statValue: { fontFamily: fonts.bold, fontSize: 20, color: colors.text },
  statLabel: { fontFamily: fonts.medium, fontSize: 11, color: colors.muted, textAlign: 'center' },
  progress: { backgroundColor: colors.sidebar, borderRadius: radius.xl, padding: space[4], gap: space[2], borderBottomWidth: 3, borderBottomColor: colors.accent },
  progressHead: { flexDirection: 'row', alignItems: 'baseline', justifyContent: 'space-between' },
  progressTitle: { fontFamily: fonts.bold, fontSize: 20, color: colors.onBrand },
  progressLate: { fontFamily: fonts.semibold, fontSize: 14, color: '#ff8a8f' },
  track: { height: 8, borderRadius: radius.pill, backgroundColor: 'rgba(255,255,255,0.15)', overflow: 'hidden' },
  fill: { height: 8, borderRadius: radius.pill, backgroundColor: colors.accent },
  progressNext: { fontFamily: fonts.regular, fontSize: 13, color: colors.sidebarInk },
  event: { flexDirection: 'row', alignItems: 'center', gap: space[3], backgroundColor: colors.surface, borderRadius: radius.lg, borderWidth: 1, borderColor: colors.border, borderLeftWidth: 4, paddingVertical: space[3], paddingHorizontal: space[3], minHeight: 56 },
  eventTime: { width: 46, alignItems: 'flex-start' },
  eventStart: { fontFamily: fonts.bold, fontSize: 15, color: colors.text },
  eventEnd: { fontFamily: fonts.regular, fontSize: 12, color: colors.muted },
  eventTitle: { fontFamily: fonts.semibold, fontSize: 15.5, color: colors.text },
  eventMeta: { fontFamily: fonts.regular, fontSize: 12.5, color: colors.muted },
  eventDoneText: { color: colors.muted, textDecorationLine: 'line-through' },
  eventIcon: { width: 34, height: 34, borderRadius: 10, alignItems: 'center', justifyContent: 'center' },
  todayBtn: { paddingHorizontal: space[3], paddingVertical: space[2], borderRadius: radius.pill, backgroundColor: colors.brandSoft },
  todayText: { fontFamily: fonts.semibold, color: colors.brandStrong },
});
