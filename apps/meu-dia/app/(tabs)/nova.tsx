import Ionicons from '@expo/vector-icons/Ionicons';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState, type ComponentProps } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { ApiError, type FieldErrors } from '../../src/api/client';
import type { EventType, Person, Recurrence, RepeatFrequency } from '../../src/api/team';
import { useAuth } from '../../src/auth/AuthContext';
import { addDays, dayKey, longDay, shortDay } from '../../src/lib/day';
import { parseDate, parseTime } from '../../src/lib/format';
import { REPEAT_OPTIONS, nextDates } from '../../src/lib/repeat';
import { colors, fonts, radius, space } from '../../src/theme';
import { PersonAvatar } from '../../src/ui/PersonAvatar';
import { EVENT_TONE } from '../../src/ui/tones';
import { dialog } from '../../src/ui/Dialog';
import { Body, Button, Card, Field, IconRow, Screen, SectionTitle } from '../../src/ui/kit';
import { useOfflineApi, wasSaved } from '../../src/lib/meuDiaOffline';

const TYPES: { value: EventType; label: string; icon: ComponentProps<typeof Ionicons>['name'] }[] = [
  { value: 'task', label: 'Tarefa', icon: 'checkbox-outline' },
  { value: 'meeting', label: 'Compromisso', icon: 'people-outline' },
  { value: 'support', label: 'Atendimento', icon: 'chatbubbles-outline' },
  { value: 'deadline', label: 'Prazo', icon: 'flag-outline' },
  { value: 'visit', label: 'Visita', icon: 'business-outline' },
];

/** Rótulos curtos do Repetir no seletor de 4 (ADR 0797); o leitor de tela ouve o rótulo inteiro. */
const SHORT_REPEAT: Record<RepeatFrequency | 'none', string> = { none: 'Não', daily: 'Todo dia', every_15_days: '15 em 15', every_30_days: '30 em 30' };

/** "2026-12-14" → "Seg 14". */
function weekdayShort(iso: string): string {
  const label = shortDay(iso);
  return `${label.charAt(0).toUpperCase()}${label.slice(1, 3)} ${Number(iso.slice(8, 10))}`;
}

function br(iso: string): string {
  const [y, m, d] = iso.split('-');
  return `${d}/${m}/${y}`;
}

/**
 * Nova tarefa na agenda (POST /api/v1/my-day/events). Para você ou, com "ver a equipe", para outra pessoa: ela recebe
 * um aviso no celular e a tarefa aparece no Meu Dia dela. Vindo de um chamado em "Para agendar", já chega preenchida.
 * Repetir (ADR 0689, simplificado na ADR 0701): Não repetir, Todo dia, De 15 em 15 dias ou De 30 em 30 dias, contados
 * a partir do dia de início (o campo Dia vira "A partir do dia" e mostra as próximas datas); as próximas entram sozinhas na agenda. Embaixo, a lista das suas tarefas que se repetem, com Parar de repetir.
 * Desenho de 07/12 (ADR 0797): tipos com ícone, blocos Quando, Para quem e Repetir, Detalhes recolhido e Salvar fixo acima das abas.
 */
export default function NewTask() {
  const { api, me } = useAuth();
  const offlineApi = useOfflineApi();
  const params = useLocalSearchParams<{ ticket_id?: string; title?: string; type?: string; for?: string; copy?: string; description?: string; date?: string; start?: string; end?: string }>();
  const today = dayKey(new Date());
  const [title, setTitle] = useState('');
  const [date, setDate] = useState(br(today));
  const [start, setStart] = useState('09:00');
  const [end, setEnd] = useState('');
  const [type, setType] = useState<EventType>('task');
  const [description, setDescription] = useState('');
  const [assignee, setAssignee] = useState<number | null>(null);
  const [ticketId, setTicketId] = useState<number | null>(null);
  const [team, setTeam] = useState<Person[]>([]);
  const [errors, setErrors] = useState<FieldErrors>({});
  const [busy, setBusy] = useState(false);
  const [repeat, setRepeat] = useState<RepeatFrequency | 'none'>('none');
  const [until, setUntil] = useState('');
  const [rules, setRules] = useState<Recurrence[]>([]);
  const [pickDate, setPickDate] = useState(false);
  const [showDetails, setShowDetails] = useState(false);

  function loadRules() {
    api.recurrences().then(setRules, () => setRules([]));
  }
  useEffect(loadRules, [api]);

  useEffect(() => {
    if (params.ticket_id) {
      setTicketId(Number(params.ticket_id) || null);
      setTitle(typeof params.title === 'string' ? params.title.slice(0, 180) : '');
      setType('support');
    }
    if (params.for) setAssignee(Number(params.for) || null);
  }, [params.ticket_id, params.title, params.for]);

  // "Repetir em outro dia" (ADR 0679): chega com os campos do compromisso, no dia seguinte.
  useEffect(() => {
    if (params.copy !== '1') return;
    setTicketId(null);
    setTitle(typeof params.title === 'string' ? params.title.slice(0, 180) : '');
    if (params.type === 'meeting' || params.type === 'task' || params.type === 'deadline' || params.type === 'support' || params.type === 'visit') setType(params.type);
    setDescription(typeof params.description === 'string' ? params.description : '');
    if (typeof params.date === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(params.date)) setDate(br(params.date));
    if (typeof params.start === 'string' && /^\d{2}:\d{2}$/.test(params.start)) setStart(params.start);
    setEnd(typeof params.end === 'string' && /^\d{2}:\d{2}$/.test(params.end) ? params.end : '');
  }, [params.copy, params.title, params.type, params.description, params.date, params.start, params.end]);

  useEffect(() => {
    if (me?.can_see_team) {
      api.team().then(setTeam, () => setTeam([]));
    }
  }, [api, me?.can_see_team]);

  function reset() {
    setTitle('');
    setDate(br(today));
    setStart('09:00');
    setEnd('');
    setType('task');
    setDescription('');
    setAssignee(null);
    setTicketId(null);
    setRepeat('none');
    setUntil('');
    setPickDate(false);
    setShowDetails(false);
    setErrors({});
    router.setParams({ ticket_id: '', title: '', type: '', for: '' });
  }

  async function save() {
    const local: FieldErrors = {};
    const iso = parseDate(date);
    const s = parseTime(start);
    const e = end.trim() === '' ? null : parseTime(end);
    if (title.trim().length < 3) local.title = 'Diga em poucas palavras o que é (pelo menos 3 letras).';
    if (!iso) local.date = 'Data inválida. Use DD/MM/AAAA.';
    if (!s) local.start = 'Hora inválida (ex.: 09:00).';
    if (end.trim() !== '' && !e) local.end = 'Hora inválida.';
    if (s && e && e <= s) local.end = 'O fim precisa ser depois do início.';
    const untilIso = repeat !== 'none' && until.trim() !== '' ? parseDate(until) : null;
    if (repeat !== 'none' && until.trim() !== '' && !untilIso) local.repeat_until = 'Data inválida. Use DD/MM/AAAA.';
    setErrors(local);
    if (Object.keys(local).length) return;
    setBusy(true);
    try {
      const made = await offlineApi.createTask({
        title: title.trim(),
        date: iso!,
        start: s!,
        ...(e ? { end: e } : {}),
        type,
        ...(description.trim() ? { description: description.trim() } : {}),
        ...(assignee && assignee !== me?.id ? { assigned_to: assignee } : {}),
        ...(ticketId ? { ticket_id: ticketId } : {}),
        ...(repeat !== 'none' && !ticketId ? { repeat, ...(untilIso ? { repeat_until: untilIso } : {}) } : {}),
      });
      const other = assignee && assignee !== me?.id ? team.find((p) => p.id === assignee)?.name : null;
      const repeated = !!made?.recurrence_id;
      reset();
      if (repeated) loadRules();
      if (wasSaved(made)) {
        dialog.toast('Sem internet: a tarefa ficou guardada no celular e vai sozinha');
        return;
      }
      dialog.toast(repeated ? (other ? `Tarefa que se repete enviada para ${other}` : 'Tarefa que se repete criada') : other ? `Tarefa enviada para ${other}` : 'Tarefa marcada');
      router.navigate({ pathname: '/', params: { date: iso! } });
    } catch (err) {
      if (err instanceof ApiError && Object.keys(err.fields).length) setErrors(err.fields);
      else await dialog.notice({ title: 'Não deu para salvar', message: err instanceof ApiError ? err.message : 'Tente de novo.', tone: 'error' });
    } finally {
      setBusy(false);
    }
  }

  async function stop(r: Recurrence) {
    const ok = await dialog.confirm({
      title: 'Parar de repetir?',
      message: `"${r.title}" (${r.label.toLowerCase()}) deixa de entrar sozinha. As datas de amanhã em diante saem da agenda; o que já passou fica.`,
      confirm: 'Parar de repetir',
    });
    if (!ok) return;
    try {
      await api.stopRecurrence(r.id);
      dialog.toast('Não se repete mais');
      loadRules();
    } catch (err) {
      await dialog.notice({ title: 'Não deu certo', message: err instanceof ApiError ? err.message : 'Tente de novo.', tone: 'error' });
    }
  }

  const repeating = repeat !== 'none' && !ticketId;
  const upcoming = repeating ? nextDates(parseDate(date), repeat) : [];

  const iso = parseDate(date);
  const shortcuts = [
    { value: today, label: 'Hoje' },
    { value: addDays(today, 1), label: 'Amanhã' },
    { value: addDays(today, 7), label: weekdayShort(addDays(today, 7)) },
  ];
  const onShortcut = !!iso && shortcuts.some((x) => x.value === iso);
  const showDate = pickDate || !onShortcut;
  const people = me ? [{ id: me.id, name: me.name, short: 'Eu', photo: me.photo ?? null }, ...team.filter((p) => p.id !== me.id).map((p) => ({ id: p.id, name: p.name, short: p.name.split(/\s+/)[0] ?? p.name, photo: null }))] : [];
  const who = assignee ?? me?.id;
  const saveLabel = iso && parseTime(start) ? `Salvar para ${iso === today ? 'hoje' : iso === addDays(today, 1) ? 'amanhã' : shortDay(iso)}, ${parseTime(start)}` : 'Salvar tarefa';

  return (
    <Screen
      tab
      title="Nova tarefa"
      subtitle={ticketId ? 'Horário para atender o chamado' : 'Entra no Meu Dia de quem vai fazer'}
      right={
        ticketId || title ? (
          <Pressable onPress={reset} accessibilityRole="button" style={styles.clear} hitSlop={6}>
            <Text style={styles.clearText}>Limpar</Text>
          </Pressable>
        ) : null
      }
      footer={<Button title={saveLabel} onPress={save} busy={busy} />}
    >
      <Field label="O que fazer" value={title} onChangeText={setTitle} error={errors.title} maxLength={180} placeholder="Ex.: Ligar para o síndico do Lafayette" />

      {/* Os 5 tipos com ícone numa linha (ADR 0797). */}
      <View style={styles.types} accessibilityRole="radiogroup" accessibilityLabel="Tipo">
        {TYPES.map((t) => {
          const on = t.value === type;
          const tone = EVENT_TONE[t.value];
          return (
            <Pressable key={t.value} onPress={() => setType(t.value)} accessibilityRole="radio" accessibilityState={{ selected: on }} accessibilityLabel={t.label} style={[styles.type, on && { backgroundColor: tone.bg, borderColor: tone.bar, borderWidth: 1.5 }]}>
              <Ionicons name={t.icon} size={19} color={on ? tone.icon : colors.faint} />
              <Text style={[styles.typeText, on && { color: tone.icon }]} numberOfLines={1}>
                {t.label}
              </Text>
            </Pressable>
          );
        })}
      </View>

      <Card style={styles.block}>
        <BlockTitle icon="calendar">Quando</BlockTitle>
        <View style={styles.segRow}>
          {shortcuts.map((x) => {
            const on = !pickDate && iso === x.value;
            return (
              <Pressable key={x.value} onPress={() => { setPickDate(false); setDate(br(x.value)); }} accessibilityRole="radio" accessibilityState={{ selected: on }} style={[styles.seg, on && styles.segOn]}>
                <Text style={[styles.segText, on && styles.segTextOn]}>{x.label}</Text>
              </Pressable>
            );
          })}
          <Pressable onPress={() => setPickDate(true)} accessibilityRole="radio" accessibilityState={{ selected: showDate }} style={[styles.seg, showDate && styles.segOn]}>
            <Text style={[styles.segText, showDate && styles.segTextOn]}>Outro dia</Text>
          </Pressable>
        </View>
        {showDate ? <Field label={repeating ? 'A partir do dia' : 'Dia'} value={date} onChangeText={setDate} mask="date" error={errors.date} /> : null}
        <View style={styles.times}>
          <View style={{ flex: 1 }}>
            <Field label="Começa às" value={start} onChangeText={setStart} mask="time" error={errors.start} />
          </View>
          <View style={{ flex: 1 }}>
            <Field label="Termina (opcional)" value={end} onChangeText={setEnd} mask="time" error={errors.end} placeholder="HH:MM" />
          </View>
        </View>
        {iso ? (
          <Text style={styles.hint}>
            {longDay(iso)}
            {repeating && upcoming.length ? ` · a contagem parte deste dia. Próximas: ${upcoming.join(', ')}...` : ''}
          </Text>
        ) : null}
      </Card>

      <Card style={styles.block}>
        <BlockTitle icon="person">Para quem</BlockTitle>
        {me?.can_see_team && team.length > 0 ? (
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.people}>
            {people.map((p) => {
              const on = p.id === who;
              return (
                <Pressable key={p.id} onPress={() => setAssignee(p.id === me!.id ? null : p.id)} accessibilityRole="radio" accessibilityState={{ selected: on }} accessibilityLabel={p.id === me!.id ? 'Para mim' : `Para ${p.name}`} style={styles.person}>
                  <View style={[styles.personRing, on && styles.personRingOn]}>
                    <PersonAvatar name={p.name} photo={p.photo} size={42} />
                  </View>
                  <Text style={[styles.personName, on && { color: colors.brand }]} numberOfLines={1}>
                    {p.short}
                  </Text>
                </Pressable>
              );
            })}
          </ScrollView>
        ) : (
          <Body muted>A tarefa entra no seu dia. Para marcar para outra pessoa, peça a permissão "Ver o dia da equipe" no ERP.</Body>
        )}
        {errors.assigned_to ? <Text style={styles.error}>{errors.assigned_to}</Text> : null}
      </Card>

      {!ticketId ? (
        <Card style={styles.block}>
          <BlockTitle icon="repeat">Repetir</BlockTitle>
          <View style={styles.segmented} accessibilityRole="radiogroup" accessibilityLabel="Repetir">
            {REPEAT_OPTIONS.map((o) => {
              const on = o.value === repeat;
              return (
                <Pressable key={o.value} onPress={() => setRepeat(o.value)} accessibilityRole="radio" accessibilityState={{ selected: on }} accessibilityLabel={o.label} style={[styles.segmentedItem, on && styles.segmentedOn]}>
                  <Text style={[styles.segmentedText, on && { color: colors.text }]} numberOfLines={1}>
                    {SHORT_REPEAT[o.value]}
                  </Text>
                </Pressable>
              );
            })}
          </View>
          {errors.repeat ? <Text style={styles.error}>{errors.repeat}</Text> : null}
          {repeating ? <Field label="Repetir até (opcional)" hint="Vazio: repete até você parar." value={until} onChangeText={setUntil} mask="date" error={errors.repeat_until} /> : null}
        </Card>
      ) : null}

      {showDetails || description ? (
        <Field label="Detalhes (opcional)" value={description} onChangeText={setDescription} multiline maxLength={2000} />
      ) : (
        <Pressable onPress={() => setShowDetails(true)} accessibilityRole="button" style={styles.more}>
          <Ionicons name="add" size={17} color={colors.brand} />
          <Text style={styles.moreText}>Detalhes</Text>
        </Pressable>
      )}
      {errors.ticket_id ? <Text style={styles.error}>{errors.ticket_id}</Text> : null}

      {rules.length > 0 ? (
        <>
          <SectionTitle>Suas tarefas que se repetem</SectionTitle>
          {rules.map((r) => (
            <IconRow
              key={r.id}
              icon="repeat"
              title={r.title}
              subtitle={[`${r.label}, às ${r.start}`, r.condominium, r.next_on ? `próxima ${br(r.next_on).slice(0, 5)}` : null, r.ends_on ? `até ${br(r.ends_on)}` : null].filter(Boolean).join(' · ')}
              onPress={() => void stop(r)}
              accessibilityLabel={`${r.title}, ${r.label}. Toque para parar de repetir`}
            />
          ))}
        </>
      ) : null}
    </Screen>
  );
}

function BlockTitle({ icon, children }: { icon: ComponentProps<typeof Ionicons>['name']; children: string }) {
  return (
    <View style={styles.blockTitle}>
      <Ionicons name={icon} size={13} color={colors.brand} />
      <Text style={styles.blockTitleText}>{children}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  clear: { paddingHorizontal: space[3], paddingVertical: space[2], borderRadius: radius.pill, backgroundColor: colors.brandSoft },
  clearText: { fontFamily: fonts.semibold, color: colors.brandStrong },
  types: { flexDirection: 'row', gap: 6 },
  type: { flex: 1, alignItems: 'center', gap: 3, paddingVertical: 8, borderRadius: 12, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border },
  typeText: { fontFamily: fonts.semibold, fontSize: 10.5, color: colors.muted },
  block: { gap: space[3] },
  blockTitle: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  blockTitleText: { fontFamily: fonts.bold, fontSize: 12, letterSpacing: 0.8, color: colors.muted, textTransform: 'uppercase' },
  segRow: { flexDirection: 'row', gap: 6 },
  seg: { flex: 1, alignItems: 'center', paddingVertical: 9, borderRadius: 10, backgroundColor: colors.surfaceMuted },
  segOn: { backgroundColor: colors.brand },
  segText: { fontFamily: fonts.semibold, fontSize: 13, color: colors.muted },
  segTextOn: { color: colors.onBrand },
  times: { flexDirection: 'row', gap: space[2] },
  hint: { fontFamily: fonts.regular, fontSize: 12, color: colors.muted },
  people: { gap: space[4] },
  person: { alignItems: 'center', width: 56 },
  personRing: { padding: 3, borderRadius: 27, borderWidth: 2, borderColor: 'transparent' },
  personRingOn: { borderColor: colors.brand },
  personName: { fontFamily: fonts.semibold, fontSize: 12, color: colors.muted, marginTop: 4 },
  segmented: { flexDirection: 'row', backgroundColor: colors.surfaceMuted, borderRadius: 11, padding: 3 },
  segmentedItem: { flex: 1, alignItems: 'center', paddingVertical: 8, borderRadius: 9 },
  segmentedOn: { backgroundColor: colors.surface, shadowColor: '#000', shadowOpacity: 0.08, shadowRadius: 3, shadowOffset: { width: 0, height: 1 }, elevation: 1 },
  segmentedText: { fontFamily: fonts.semibold, fontSize: 12.5, color: colors.muted },
  more: { flexDirection: 'row', alignItems: 'center', gap: 4, paddingVertical: space[1] },
  moreText: { fontFamily: fonts.semibold, fontSize: 14, color: colors.brand },
  error: { color: colors.danger, fontFamily: fonts.medium },
});
