import Ionicons from '@expo/vector-icons/Ionicons';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useRef, useState, type ComponentProps, type ReactNode } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { ApiError } from '../../src/api/client';
import type { Bill, Day, DayEvent, OverdueItem, Routine, Ticket } from '../../src/api/team';
import { billActions, billSubtitle, billTone } from '../../src/lib/bills';
import { routineActions } from '../../src/lib/routines';
import { money } from '../../src/lib/format';
import { useAuth } from '../../src/auth/AuthContext';
import { usePerson } from '../../src/auth/PersonContext';
import { dayProgress, eventTone, firstName, greeting, type EventTone, KIND_LABEL, lateLabel, lateShort, longDay, nowIndex, overdueItems, relativeDay, shortDay, stripTone, untilLabel } from '../../src/lib/day';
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
import { Body, Empty, ErrorBox, IconRow, Loading, Screen, SectionTitle } from '../../src/ui/kit';
import { ProgressRing } from '../../src/ui/ProgressRing';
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

  const now = new Date();
  const greet = isToday && !personId && firstName(me?.name) ? `${greeting(now.getHours())}, ${firstName(me?.name)}` : null;
  const owner = personId && d ? d.person.name : me?.name;

  return (
    <Screen
      tab
      title={greet ?? title}
      eyebrow={d ? longDay(d.date) : undefined}
      subtitle={personId && d ? `Dia de ${d.person.name}` : undefined}
      refreshing={day.refreshing}
      onRefresh={day.reload}
      right={
        d && !isToday ? (
          <Pressable onPress={() => setDate(d.today)} style={styles.todayBtn} accessibilityRole="button" accessibilityLabel="Voltar para hoje">
            <Text style={styles.todayText}>Hoje</Text>
          </Pressable>
        ) : (
          // A foto abre Conta, onde se escolhe de quem é o dia (ADR 0797).
          <Pressable onPress={() => router.navigate('/conta')} accessibilityRole="button" accessibilityLabel={me?.can_see_team ? 'Ver o dia de outra pessoa' : 'Abrir a conta'} hitSlop={6}>
            <PersonAvatar name={owner} photo={personId ? null : me?.photo} size={42} />
          </Pressable>
        )
      }
    >
      {day.error && !d ? <ErrorBox error={day.error} onRetry={day.reload} /> : null}
      {d ? <OfflineBanner staleAt={staleAt} waiting={outbox.waiting} noun={["ação guardada", "ações guardadas"]} /> : null}
      {d ? <DayBody d={d} isToday={isToday} onPick={setDate} onEvent={changeStatus} onLate={openLate} onSchedule={openTicket} onBill={openBill} onRoutine={openRoutine} /> : null}
    </Screen>
  );
}

type IconName = ComponentProps<typeof Ionicons>['name'];
type MoreKey = 'bills' | 'routines' | 'visits' | 'maintenances' | 'tickets' | 'team' | 'deadlines';

/**
 * Corpo de Hoje no desenho de 07/12 (ADR 0797): faixa dos 7 dias na largura, cartão azul com o andamento e o próximo,
 * atrasadas em linhas curtas, agenda com a linha dourada do "agora" e o resto do dia em blocos de "Também hoje"
 * que abrem a lista completa logo abaixo, com o mesmo menu de antes.
 */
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
  const [open, setOpen] = useState<MoreKey | null>(null);
  const late = overdueItems(d);
  const events = d.events.filter((e) => e.status !== 'cancelled').sort((a, b) => a.start.localeCompare(b.start));
  const now = new Date();
  const hhmm = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
  const nowAt = isToday ? nowIndex(events, hhmm) : -1;
  // A faixa cabe na largura com 7 dias (o ERP manda 3 antes e 3 depois); se vier mais, fica a janela do dia escolhido.
  const sel = Math.max(0, d.strip.findIndex((x) => x.selected));
  const from = Math.max(0, Math.min(sel - 3, d.strip.length - 7));
  const strip = d.strip.slice(from, from + 7);

  const bills = d.day_bills ?? [];
  const routines = d.day_routines ?? [];
  const maintenances = d.day_maintenances ?? [];
  const tickets = isToday ? [...d.day_deadlines, ...d.to_schedule, ...d.waiting, ...(d.unassigned ?? [])] : d.day_deadlines;
  const teamLate = isToday ? d.team_late ?? [] : [];
  const deadlines = isToday ? d.deadlines : [];
  const openBillsCents = bills.filter((b) => !b.paid_on).reduce((sum, b) => sum + b.amount_cents, 0);
  const plural = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;

  const tiles: { key: MoreKey; icon: IconName; tint: string; bg: string; title: string; sub: string }[] = [];
  if (bills.length > 0) {
    const auto = bills.filter((b) => b.automatic).length;
    tiles.push({ key: 'bills', icon: 'cash-outline', tint: colors.brandStrong, bg: colors.brandSoft, title: plural(bills.length, 'conta', 'contas'), sub: [money(openBillsCents), auto ? `${auto} em débito` : null].filter(Boolean).join(' · ') });
  }
  if (routines.length > 0) {
    tiles.push({ key: 'routines', icon: 'list-outline', tint: colors.brand, bg: colors.brandSoft, title: plural(routines.length, 'rotina', 'rotinas'), sub: routines[0]!.title });
  }
  if (d.day_visits.length > 0) {
    const v = d.day_visits[0]!;
    tiles.push({ key: 'visits', icon: 'clipboard-outline', tint: v.overdue ? colors.danger : colors.info, bg: v.overdue ? colors.dangerSoft : colors.infoSoft, title: plural(d.day_visits.length, 'vistoria', 'vistorias'), sub: v.condominium });
  }
  if (maintenances.length > 0) {
    const anyLate = maintenances.some((m) => m.overdue);
    tiles.push({ key: 'maintenances', icon: 'construct-outline', tint: anyLate ? colors.danger : colors.warning, bg: anyLate ? colors.dangerSoft : colors.warningSoft, title: plural(maintenances.length, 'manutenção', 'manutenções'), sub: maintenances[0]!.service });
  }
  if (tickets.length > 0) {
    const unassigned = isToday ? d.unassigned?.length ?? 0 : 0;
    const red = unassigned > 0 || tickets.some((t) => t.overdue || t.priority === 'urgent');
    tiles.push({
      key: 'tickets',
      icon: 'chatbubbles-outline',
      tint: red ? colors.danger : colors.brandStrong,
      bg: red ? colors.dangerSoft : colors.brandSoft,
      title: plural(tickets.length, 'chamado', 'chamados'),
      sub: unassigned > 0 ? plural(unassigned, 'sem responsável', 'sem responsável') : isToday && d.to_schedule.length > 0 ? `${d.to_schedule.length} para agendar` : 'prazo neste dia',
    });
  }
  if (teamLate.length > 0) {
    const first = teamLate[0]!;
    tiles.push({ key: 'team', icon: 'people-outline', tint: colors.danger, bg: colors.dangerSoft, title: 'Na equipe', sub: `${firstName(first.name)}: ${plural(first.count, 'atrasada', 'atrasadas')}` });
  }
  if (deadlines.length > 0) {
    tiles.push({ key: 'deadlines', icon: 'document-text-outline', tint: colors.warning, bg: colors.warningSoft, title: plural(deadlines.length, 'vencimento', 'vencimentos'), sub: deadlines[0]!.label });
  }

  return (
    <>
      <View style={styles.strip}>
        {strip.map((s) => {
          const tone = stripTone(s, d.today, late);
          const on = s.selected;
          return (
            <Pressable
              key={s.date}
              onPress={() => onPick(s.date)}
              accessibilityRole="button"
              accessibilityLabel={`${shortDay(s.date)}${s.today ? ', hoje' : ''}${s.count ? `, ${s.count} itens` : ''}${tone === 'late' ? ', com tarefa atrasada' : ''}`}
              accessibilityState={{ selected: on }}
              style={[styles.dayChip, on && styles.dayChipOn, s.today && !on && styles.dayChipToday]}
            >
              <Text style={[styles.dayWeek, on && styles.onBrand, tone === 'late' && !on && styles.lateInk]}>{s.weekday}</Text>
              <Text style={[styles.dayNum, on && styles.onBrand, tone === 'late' && !on && styles.lateInk]}>{s.day}</Text>
              <View style={[styles.dot, { backgroundColor: tone === 'late' ? colors.danger : tone === 'busy' ? (on ? colors.accent : colors.brand) : 'transparent' }]} />
            </Pressable>
          );
        })}
      </View>

      {isToday ? <Progress d={d} late={late.length} now={hhmm} /> : null}

      {isToday && late.length > 0 ? (
        <View style={styles.lateBox} accessibilityRole="summary">
          <View style={styles.lateHead}>
            <Ionicons name="alert-circle" size={19} color={colors.danger} />
            <Text style={styles.lateTitle}>{late.length === 1 ? '1 atrasada' : `${late.length} atrasadas`}</Text>
            <Text style={styles.lateHint}>ficam aqui até fechar</Text>
          </View>
          {late.map((item) => (
            <Pressable
              key={item.key ?? `${item.kind}-${item.id}`}
              onPress={() => onLate(item)}
              style={({ pressed }) => [styles.lateRow, pressed && { opacity: 0.7 }]}
              accessibilityRole="button"
              accessibilityLabel={`${item.title}. ${KIND_LABEL[item.kind]}. ${lateLabel(item.days_late)}${item.responsible ? `. ${item.responsible.role}: ${item.responsible.name}` : ''}`}
            >
              {item.responsible ? (
                <PersonAvatar name={item.responsible.name} photo={item.responsible.photo} size={30} />
              ) : (
                <View style={styles.lateIcon}>
                  <Ionicons name="alert" size={16} color={colors.danger} />
                </View>
              )}
              <View style={{ flex: 1, minWidth: 0 }}>
                <Text style={styles.lateItem} numberOfLines={1}>
                  {item.title}
                </Text>
                <Text style={styles.lateMeta} numberOfLines={1}>
                  {[KIND_LABEL[item.kind], item.condominium, item.responsible ? `${item.responsible.role}: ${firstName(item.responsible.name)}` : null].filter(Boolean).join(' · ')}
                </Text>
              </View>
              <Text style={styles.latePill}>{lateShort(item.days_late)}</Text>
              <Ionicons name="chevron-forward" size={16} color={colors.faint} />
            </Pressable>
          ))}
        </View>
      ) : null}

      <View style={styles.agendaHead}>
        <Text style={styles.sec}>Agenda</Text>
        <Text style={styles.agendaCount}>{events.length === 1 ? '1 compromisso' : `${events.length} compromissos`}</Text>
      </View>
      {events.length === 0 ? <Empty text="Nada marcado para este dia." /> : null}
      {events.map((e, i) => (
        <View key={e.id}>
          {i === nowAt ? <NowLine time={hhmm} /> : null}
          <EventCard e={e} tone={eventTone(e, d.today)} onPress={() => onEvent(e)} />
        </View>
      ))}
      {nowAt === events.length && events.length > 0 ? <NowLine time={hhmm} /> : null}

      {tiles.length > 0 || isToday ? <Text style={[styles.sec, { marginTop: space[3] }]}>{isToday ? 'Também hoje' : 'Também neste dia'}</Text> : null}
      <View style={styles.tiles}>
        {tiles.map((t) => (
          <Tile key={t.key} icon={t.icon} tint={t.tint} bg={t.bg} title={t.title} sub={t.sub} on={open === t.key} onPress={() => setOpen(open === t.key ? null : t.key)} />
        ))}
        {isToday ? (
          <Tile icon="business-outline" tint={colors.sidebar} bg={colors.surfaceMuted} title="Visitas" sub="prédios da quinzena" onPress={() => router.push('/visitas')} />
        ) : null}
      </View>

      {open === 'bills' ? <BillList d={d} bills={bills} onBill={onBill} /> : null}
      {open === 'routines'
        ? routines.map((r) => (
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
          ))
        : null}
      {open === 'visits'
        ? d.day_visits.map((v) => (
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
          ))
        : null}
      {open === 'maintenances'
        ? maintenances.map((m) => (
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
          ))
        : null}
      {open === 'tickets' ? (
        <>
          <TicketGroup title="Prazo neste dia" list={d.day_deadlines} onPress={onSchedule} />
          {isToday ? <TicketGroup title="Para agendar" list={d.to_schedule} onPress={onSchedule} /> : null}
          {isToday ? <TicketGroup title="Aguardando o cliente" list={d.waiting} onPress={(t) => void openInSac(t.id)} /> : null}
          {isToday ? <TicketGroup title="Sem responsável no SAC" list={d.unassigned ?? []} onPress={(t) => void openInSac(t.id)} /> : null}
        </>
      ) : null}
      {open === 'team'
        ? teamLate.map((p) => (
            <IconRow
              key={`team-late-${p.person_id}`}
              icon="people-outline"
              tint={colors.danger}
              bg={colors.dangerSoft}
              title={`${p.name} · ${p.count === 1 ? '1 atrasada' : `${p.count} atrasadas`}`}
              subtitle={p.items.map((i) => i.title).join(' · ')}
              accessibilityLabel={`${p.name}, ${p.count} tarefas atrasadas desde ${shortDay(p.oldest)}`}
            />
          ))
        : null}
      {open === 'deadlines'
        ? deadlines.slice(0, 10).map((x) => (
            <IconRow key={x.id} icon="document-text-outline" tint={x.days < 0 ? colors.danger : colors.warning} bg={x.days < 0 ? colors.dangerSoft : colors.warningSoft} title={x.title} subtitle={[x.label, x.condominium].filter(Boolean).join(' · ')} />
          ))
        : null}
      {isToday && tiles.length > 0 && open === null ? <Body style={styles.tilesHint}>Toque num bloco para ver a lista.</Body> : null}
    </>
  );
}

function Tile({ icon, tint, bg, title, sub, on, onPress }: { icon: IconName; tint: string; bg: string; title: string; sub: string; on?: boolean; onPress(): void }) {
  return (
    <Pressable
      onPress={onPress}
      style={({ pressed }) => [styles.tile, on && styles.tileOn, pressed && { opacity: 0.75 }]}
      accessibilityRole="button"
      accessibilityState={{ expanded: !!on }}
      accessibilityLabel={`${title}, ${sub}`}
    >
      <View style={[styles.tileIcon, { backgroundColor: bg }]}>
        <Ionicons name={icon} size={17} color={tint} />
      </View>
      <View style={{ flex: 1, minWidth: 0 }}>
        <Text style={styles.tileTitle} numberOfLines={1}>
          {title}
        </Text>
        <Text style={styles.tileSub} numberOfLines={1}>
          {sub}
        </Text>
      </View>
    </Pressable>
  );
}

function TicketGroup({ title, list, onPress }: { title: string; list: Ticket[]; onPress(t: Ticket): void }): ReactNode {
  if (list.length === 0) return null;
  return (
    <>
      <SectionTitle>{title}</SectionTitle>
      {list.map((t) => (
        <TicketRow key={`${title}-${t.id}`} t={t} onPress={() => onPress(t)} />
      ))}
    </>
  );
}

/** Contas a pagar do dia, com o valor à direita e o resumo da semana (ADR 0706). */
function BillList({ d, bills, onBill }: { d: Day; bills: Bill[]; onBill(b: Bill): void }) {
  const week = d.summary.week_bills;
  const tint = { paid: colors.success, late: colors.danger, auto: colors.warning, open: colors.brandStrong } as const;
  const bg = { paid: colors.successSoft, late: colors.dangerSoft, auto: colors.warningSoft, open: colors.brandSoft } as const;
  return (
    <>
      {week && week.count > 0 ? (
        <Body style={styles.billsWeek}>
          {`Semana: ${week.open} em aberto de ${week.count} · ${money(week.open_cents)}${week.automatic ? ` · ${week.automatic} em débito automático` : ''}`}
        </Body>
      ) : null}
      {bills.map((b) => {
        const tone = billTone(b, d.today);
        return (
          <IconRow
            key={b.id}
            icon={tone === 'paid' ? 'checkmark-circle' : b.automatic ? 'repeat-outline' : 'cash-outline'}
            tint={tint[tone]}
            bg={bg[tone]}
            title={b.description}
            subtitle={billSubtitle(b, d.today)}
            right={<Text style={[styles.billValue, tone === 'paid' && { color: colors.success }]}>{money(b.amount_cents)}</Text>}
            onPress={() => onBill(b)}
            accessibilityLabel={`${b.description}, ${money(b.amount_cents)}. ${billSubtitle(b, d.today)}. Toque para marcar`}
          />
        );
      })}
    </>
  );
}

/** Cartão azul de Hoje: anel com N de M feitos e o próximo compromisso com quanto falta (ADR 0797). */
function Progress({ d, late, now }: { d: Day; late: number; now: string }) {
  const p = dayProgress(d, late, now);
  if (p.total === 0 && late === 0) return null;
  const allDone = p.total > 0 && p.done === p.total;
  return (
    <View style={styles.progress} accessibilityRole="summary" accessibilityLabel={`${p.done} de ${p.total} feitos${p.next ? `. Próximo às ${p.next.start}: ${p.next.title}` : ''}`}>
      <ProgressRing size={70} width={7} percent={p.percent} color={colors.accent} track="rgba(255,255,255,0.16)">
        <Text style={styles.ringValue}>
          {p.done}/{p.total}
        </Text>
        <Text style={styles.ringLabel}>{p.done === 1 ? 'feito' : 'feitos'}</Text>
      </ProgressRing>
      <View style={{ flex: 1, minWidth: 0 }}>
        {p.next ? (
          <>
            <Text style={styles.nextEyebrow}>Próximo · {untilLabel(now, p.next.start)}</Text>
            <Text style={styles.nextTitle} numberOfLines={2}>
              {p.next.start} {p.next.title}
            </Text>
            {p.next.condominium ? (
              <Text style={styles.nextMeta} numberOfLines={1}>
                {p.next.condominium}
              </Text>
            ) : null}
          </>
        ) : (
          <Text style={styles.nextTitle}>{allDone ? 'Tudo feito por hoje.' : 'Nenhum compromisso pela frente hoje.'}</Text>
        )}
      </View>
    </View>
  );
}

/** Linha dourada do "agora" entre os compromissos de hoje. */
function NowLine({ time }: { time: string }) {
  return (
    <View style={styles.nowRow} accessibilityLabel={`Agora, ${time}`}>
      <Text style={styles.nowTime}>{time}</Text>
      <View style={styles.nowDot} />
      <View style={styles.nowLine} />
      <Text style={styles.nowText}>agora</Text>
    </View>
  );
}

/** Compromisso: hora à esquerda, cartão com a borda da cor do tipo e o círculo de feito à direita. */
function EventCard({ e, tone, onPress }: { e: DayEvent; tone: EventTone; onPress: () => void }) {
  const t = TONE[tone];
  const done = tone === 'done';
  const lateTone = tone === 'late';
  return (
    <View style={styles.eventRow}>
      <View style={styles.eventTime}>
        <Text style={[styles.eventStart, done && { color: colors.faint }, lateTone && { color: colors.danger }]}>{e.start}</Text>
        {e.end ? <Text style={styles.eventEnd}>{e.end}</Text> : null}
      </View>
      <Pressable
        onPress={onPress}
        style={({ pressed }) => [styles.event, { borderLeftColor: t.bar }, done && styles.eventDone, pressed && { opacity: 0.75 }]}
        accessibilityRole="button"
        accessibilityLabel={`${e.start}, ${e.title}${done ? ', concluída' : lateTone ? ', atrasada' : ''}. Toque para concluir, adiar ou cancelar`}
      >
        <View style={{ flex: 1, minWidth: 0, gap: 2 }}>
          <Text style={[styles.eventTitle, done && { color: colors.muted }]} numberOfLines={2}>
            {e.title}
          </Text>
          <Text style={[styles.eventMeta, lateTone && { color: colors.danger }]} numberOfLines={1}>
            {[e.type_label, e.repeat_label ? `↻ ${e.repeat_label}` : null, e.shift_label, e.condominium, e.protocol, lateTone ? 'Atrasada' : null].filter(Boolean).join(' · ')}
          </Text>
        </View>
        {done ? (
          <View style={styles.doneMark}>
            <Ionicons name="checkmark" size={16} color={colors.onBrand} />
          </View>
        ) : (
          <View style={[styles.openMark, lateTone && { borderColor: colors.danger }]} />
        )}
      </Pressable>
    </View>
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

const styles = StyleSheet.create({
  billsWeek: { marginBottom: space[1], color: colors.muted, fontSize: 13 },
  billValue: { fontFamily: fonts.bold, fontSize: 14.5, color: colors.text },
  strip: { flexDirection: 'row', justifyContent: 'space-between', gap: 2 },
  dayChip: { flex: 1, maxWidth: 52, paddingTop: 7, paddingBottom: 6, borderRadius: 14, alignItems: 'center', gap: 1 },
  dayChipOn: { backgroundColor: colors.brand },
  dayChipToday: { backgroundColor: colors.brandSoft },
  dayWeek: { fontFamily: fonts.medium, fontSize: 12, color: colors.muted },
  dayNum: { fontFamily: fonts.bold, fontSize: 18, color: colors.text },
  dot: { width: 5, height: 5, borderRadius: 3, marginTop: 1 },
  onBrand: { color: colors.onBrand },
  lateInk: { color: colors.danger },
  progress: { flexDirection: 'row', alignItems: 'center', gap: space[4], backgroundColor: colors.sidebar, borderRadius: radius.xl, paddingVertical: 14, paddingHorizontal: space[4] },
  ringValue: { fontFamily: fonts.bold, fontSize: 17, color: colors.onBrand, letterSpacing: -0.4 },
  ringLabel: { fontFamily: fonts.medium, fontSize: 10, color: colors.sidebarInk },
  nextEyebrow: { fontFamily: fonts.semibold, fontSize: 11.5, letterSpacing: 0.6, color: '#e6cf7f', textTransform: 'uppercase' },
  nextTitle: { fontFamily: fonts.bold, fontSize: 16.5, color: colors.onBrand, marginTop: 2 },
  nextMeta: { fontFamily: fonts.regular, fontSize: 12.5, color: colors.sidebarInk, marginTop: 1 },
  lateBox: { backgroundColor: colors.surface, borderRadius: radius.lg, borderWidth: 1, borderColor: '#f3c3c7', overflow: 'hidden' },
  lateHead: { flexDirection: 'row', alignItems: 'center', gap: space[2], backgroundColor: colors.dangerSoft, paddingVertical: 10, paddingHorizontal: space[3] },
  lateTitle: { flex: 1, fontFamily: fonts.bold, fontSize: 15, color: colors.danger },
  lateHint: { fontFamily: fonts.regular, fontSize: 12, color: colors.danger },
  lateRow: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 9, paddingHorizontal: space[3], borderTopWidth: 1, borderTopColor: '#f6dadd' },
  lateIcon: { width: 30, height: 30, borderRadius: 15, backgroundColor: colors.dangerSoft, alignItems: 'center', justifyContent: 'center' },
  lateItem: { fontFamily: fonts.semibold, fontSize: 14, color: colors.text },
  lateMeta: { fontFamily: fonts.regular, fontSize: 12, color: colors.muted },
  latePill: { fontFamily: fonts.semibold, fontSize: 11.5, color: colors.onBrand, backgroundColor: colors.danger, paddingHorizontal: 8, paddingVertical: 3, borderRadius: radius.pill, overflow: 'hidden' },
  sec: { fontFamily: fonts.bold, fontSize: 12, letterSpacing: 0.8, color: colors.muted, textTransform: 'uppercase' },
  agendaHead: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: space[2] },
  agendaCount: { fontFamily: fonts.regular, fontSize: 12.5, color: colors.muted },
  eventRow: { flexDirection: 'row', gap: 10, alignItems: 'stretch' },
  eventTime: { width: 44, alignItems: 'flex-end', paddingTop: 11 },
  eventStart: { fontFamily: fonts.bold, fontSize: 14, color: colors.text },
  eventEnd: { fontFamily: fonts.regular, fontSize: 11, color: colors.faint },
  event: { flex: 1, flexDirection: 'row', alignItems: 'center', gap: space[2], backgroundColor: colors.surface, borderRadius: 13, borderWidth: 1, borderColor: colors.border, borderLeftWidth: 4, paddingVertical: 9, paddingHorizontal: 10, minHeight: 52 },
  eventDone: { backgroundColor: colors.surfaceMuted },
  eventTitle: { fontFamily: fonts.semibold, fontSize: 14.5, color: colors.text },
  eventMeta: { fontFamily: fonts.regular, fontSize: 12, color: colors.muted },
  doneMark: { width: 26, height: 26, borderRadius: 13, backgroundColor: colors.success, alignItems: 'center', justifyContent: 'center' },
  openMark: { width: 26, height: 26, borderRadius: 13, borderWidth: 2, borderColor: colors.border },
  nowRow: { flexDirection: 'row', alignItems: 'center', gap: space[2], marginBottom: space[2] },
  nowTime: { width: 44, textAlign: 'right', fontFamily: fonts.bold, fontSize: 11.5, color: colors.accent },
  nowDot: { width: 8, height: 8, borderRadius: 4, backgroundColor: colors.accent, marginLeft: 2 },
  nowLine: { flex: 1, height: 2, backgroundColor: colors.accent, opacity: 0.6 },
  nowText: { fontFamily: fonts.semibold, fontSize: 11, color: colors.warning },
  tiles: { flexDirection: 'row', flexWrap: 'wrap', gap: space[2] },
  tile: { flexBasis: '48%', flexGrow: 1, flexDirection: 'row', alignItems: 'center', gap: 9, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, borderRadius: 14, paddingVertical: 10, paddingHorizontal: 10 },
  tileOn: { borderColor: colors.brand, borderWidth: 1.5 },
  tileIcon: { width: 34, height: 34, borderRadius: 10, alignItems: 'center', justifyContent: 'center' },
  tileTitle: { fontFamily: fonts.bold, fontSize: 14, color: colors.text },
  tileSub: { fontFamily: fonts.regular, fontSize: 11.5, color: colors.muted },
  tilesHint: { fontSize: 12, color: colors.faint, textAlign: 'center' },
  todayBtn: { paddingHorizontal: space[3], paddingVertical: space[2], borderRadius: radius.pill, backgroundColor: colors.brandSoft },
  todayText: { fontFamily: fonts.semibold, color: colors.brandStrong },
});
