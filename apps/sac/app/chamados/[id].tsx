import Ionicons from '@expo/vector-icons/Ionicons';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useRef, useState, type ComponentProps } from 'react';
import { ActivityIndicator, Image, KeyboardAvoidingView, Linking, Platform, Pressable, RefreshControl, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { ApiError, type UploadFile } from '../../src/api/client';
import type { Message, TicketPriority, TicketStatus } from '../../src/api/sac';
import { useAuth } from '../../src/auth/AuthContext';
import { CHANNEL_LABELS, channelOf, dueBadge, isFinal, PRIORITY_COLORS, PRIORITY_LABELS, STATUS_LABELS, when } from '../../src/lib/tickets';
import { whatsappUrl } from '../../src/lib/format';
import { MAX_PHOTOS, openAttachment, pickPhotos, type PhotoSource } from '../../src/lib/files';
import { useOutbox } from '../../src/lib/OutboxContext';
import type { OutboxItem } from '../../src/lib/outbox';
import { ticketRef, useCopy, type AnswerPayload } from '../../src/lib/sacOffline';
import { useResource } from '../../src/lib/useResource';
import { clock, useTimer } from '../../src/lib/useTimer';
import { colors, fonts, radius, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { ErrorBox, Loading } from '../../src/ui/kit';
import { PersonAvatar } from '../../src/ui/PersonAvatar';
import { OfflineBanner } from '../../src/ui/OfflineBanner';

const STATUSES: TicketStatus[] = ['open', 'in_progress', 'waiting_customer', 'resolved', 'closed'];
const PRIORITIES: TicketPriority[] = ['low', 'medium', 'high', 'urgent'];

function isFinalStatus(status: TicketStatus | undefined): boolean {
  return status !== undefined && isFinal(status);
}

/**
 * Um chamado do SAC (visual da ADR 0796): topo curto com protocolo, cronômetro e selos que se tocam para trocar
 * situação, prioridade e responsável; quem pediu com Ligar, WhatsApp e E-mail; a conversa (com notas internas e as
 * respostas guardadas sem internet, ADR 0791); e a resposta presa embaixo, como no WhatsApp, com Resolver ao lado.
 */
export default function Chamado() {
  const { api, me } = useAuth();
  const { id } = useLocalSearchParams<{ id: string }>();
  const ticketId = Number(id);
  const outbox = useOutbox();
  const copy = useCopy();
  // Sem internet, o chamado abre com a cópia guardada no celular (ADR 0791).
  const detail = useResource(() => copy.withCopy(ticketRef(ticketId), () => api.ticket(ticketId)), [ticketId]);
  const saved = outbox.forRef(ticketRef(ticketId));
  // Uma resposta guardada chegou ao ERP: recarrega a conversa.
  const savedCount = useRef(saved.length);
  useEffect(() => {
    if (saved.length < savedCount.current) void detail.reload();
    savedCount.current = saved.length;
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [saved.length]);
  const options = useResource(() => api.options(), []);
  const [text, setText] = useState('');
  const [internal, setInternal] = useState(false);
  const [busy, setBusy] = useState<string | null>(null);
  const [photos, setPhotos] = useState<UploadFile[]>([]);
  const [history, setHistory] = useState(false);
  const insets = useSafeAreaInsets();
  const timer = useTimer(detail.data?.can_attend === true && !isFinalStatus(detail.data?.ticket.status));
  const d = detail.data;
  const t = d?.ticket;

  async function act(key: string, run: () => Promise<unknown>, done: string) {
    setBusy(key);
    try {
      await run();
      dialog.toast(done);
      await detail.reload();
    } catch (e) {
      await dialog.notice({ title: 'Não deu certo', message: e instanceof ApiError ? e.message : 'Tente de novo em instantes.', tone: 'error' });
    } finally {
      setBusy(null);
    }
  }

  async function send(resolve: boolean) {
    const body = text.trim();
    if (body.length < 2) {
      await dialog.notice({ title: 'Escreva a resposta', message: 'A mensagem precisa ter pelo menos 2 letras.', tone: 'info' });
      return;
    }
    setBusy(resolve ? 'resolve' : 'send');
    try {
      // Sem sinal, a resposta e as fotos ficam guardadas no celular e vão sozinhas depois, sem repetir (ADR 0791).
      const done = await outbox.submit({
        kind: 'answer',
        label: `${internal ? 'Nota interna' : 'Resposta'} no chamado ${t?.protocol ?? ticketId}`,
        ref: ticketRef(ticketId),
        payload: { ticketId, protocol: t?.protocol ?? '', message: body, internal, resolve: resolve && !internal, timeSpent: timer.seconds },
        files: photos,
      });
      setText('');
      setPhotos([]);
      timer.reset();
      if (done.kind === 'saved') {
        dialog.toast('Sem internet: guardada no celular, vai sozinha');
        return;
      }
      dialog.toast(internal ? 'Nota interna registrada' : resolve ? 'Resposta enviada e chamado resolvido' : 'Resposta enviada');
      await detail.reload();
    } catch (e) {
      await dialog.notice({ title: 'Não deu certo', message: e instanceof ApiError ? e.message : 'Tente de novo em instantes.', tone: 'error' });
    } finally {
      setBusy(null);
    }
  }

  async function savedAction(id: string, refused: boolean) {
    const i = await dialog.choose({
      title: refused ? 'O ERP não aceitou esta resposta' : 'Resposta guardada no celular',
      options: [{ label: refused ? 'Tentar de novo' : 'Enviar agora', icon: 'cloud-upload' }, { label: 'Apagar do celular', icon: 'trash', danger: true }],
    });
    if (i === 0) {
      if (refused) outbox.retry(id);
      else void outbox.sendAll();
    }
    if (i === 1 && (await dialog.confirm({ title: 'Apagar esta resposta?', message: 'Ela ainda não chegou ao ERP. As fotos também são apagadas.', confirm: 'Apagar' }))) {
      outbox.discard(id);
    }
  }

  async function addPhotos(source: PhotoSource) {
    const picked = await pickPhotos(source, MAX_PHOTOS - photos.length);
    if (picked.length > 0) setPhotos((cur) => [...cur, ...picked].slice(0, MAX_PHOTOS));
  }

  async function open(url: string, name: string) {
    try {
      await openAttachment(url, api.authHeaders(), name);
    } catch (e) {
      await dialog.notice({ title: 'Não abriu', message: e instanceof ApiError ? e.message : 'Tente de novo em instantes.', tone: 'error' });
    }
  }

  async function pickStatus() {
    const i = await dialog.choose({ title: 'Situação do chamado', options: STATUSES.map((s) => ({ label: STATUS_LABELS[s] })) });
    if (i !== null && t && STATUSES[i] !== t.status) await act('status', () => api.triage(ticketId, { status: STATUSES[i] }), 'Situação alterada');
  }

  async function pickPriority() {
    const i = await dialog.choose({ title: 'Prioridade', options: PRIORITIES.map((p) => ({ label: PRIORITY_LABELS[p] })) });
    if (i !== null && t && PRIORITIES[i] !== t.priority) await act('priority', () => api.triage(ticketId, { priority: PRIORITIES[i] }), 'Prioridade alterada');
  }

  async function pickAgent() {
    const agents = options.data?.agents ?? [];
    const i = await dialog.choose({ title: 'Passar para', options: [{ label: 'Ninguém (sem responsável)' }, ...agents.map((a) => ({ label: a.name }))] });
    if (i === null) return;
    const target = i === 0 ? null : agents[i - 1].id;
    await act('assign', () => api.triage(ticketId, { assigned_to: target }), target === null ? 'Chamado sem responsável' : 'Responsável alterado');
  }

  async function useTemplate() {
    const list = options.data?.templates ?? [];
    if (list.length === 0) return;
    const i = await dialog.choose({ title: 'Resposta rápida', options: list.map((x) => ({ label: x.title })) });
    if (i !== null) setText((cur) => (cur ? `${cur}\n\n` : '') + list[i].body);
  }

  async function timerMenu() {
    const i = await dialog.choose({ title: `Tempo dedicado ${clock(timer.seconds)}`, message: 'Vai junto com a próxima resposta.', options: [{ label: timer.running ? 'Pausar' : 'Continuar', icon: timer.running ? 'pause' : 'play' }, { label: 'Zerar', icon: 'refresh' }] });
    if (i === 0) timer.toggle();
    if (i === 1) timer.reset();
  }

  const mine = t?.assigned_to?.id === me?.id;
  const attend = d?.can_attend ?? false;
  const final = t ? isFinal(t.status) : false;
  const due = t ? dueBadge(t) : null;
  const channel = t ? channelOf(t) : 'equipe';
  const phone = t?.requester.phone ?? null;
  const wa = phone ? whatsappUrl(phone) : null;

  return (
    <KeyboardAvoidingView style={styles.page} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <View style={[styles.header, { paddingTop: insets.top + space[2] }]}>
        <View style={styles.headRow}>
          <Pressable onPress={() => (router.canGoBack() ? router.back() : router.replace('/'))} accessibilityRole="button" accessibilityLabel="Voltar" hitSlop={10}>
            <Ionicons name="chevron-back" size={26} color={colors.brand} />
          </Pressable>
          <View style={{ flex: 1, minWidth: 0 }}>
            <Text style={styles.title} numberOfLines={1} accessibilityRole="header">
              {t?.subject ?? 'Chamado'}
            </Text>
            {t ? (
              <Text style={styles.sub} numberOfLines={1}>
                {[t.protocol, t.condominium?.name, t.unit?.label].filter(Boolean).join(' · ')}
              </Text>
            ) : null}
          </View>
          {attend && !final ? (
            <Pressable onPress={() => void timerMenu()} accessibilityRole="button" accessibilityLabel={`Tempo dedicado ${clock(timer.seconds)}, ${timer.running ? 'contando' : 'pausado'}`} style={styles.timer}>
              <Ionicons name={timer.running ? 'stopwatch' : 'pause'} size={14} color={colors.accent} />
              <Text style={styles.timerText}>{clock(timer.seconds)}</Text>
            </Pressable>
          ) : null}
        </View>
        {t ? (
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.tags}>
            {due?.late ? (
              <View style={[styles.tag, styles.tagLate]}>
                <Ionicons name="alarm" size={12} color={colors.onBrand} />
                <Text style={[styles.tagText, { color: colors.onBrand }]}>{due.text}</Text>
              </View>
            ) : null}
            {attend && !mine && !final ? (
              <Pressable onPress={() => void act('take', () => api.take(ticketId), 'Chamado é seu agora')} disabled={busy === 'take'} accessibilityRole="button" style={[styles.tag, styles.tagTake]}>
                {busy === 'take' ? <ActivityIndicator size="small" color={colors.onBrand} /> : <Ionicons name="hand-left" size={12} color={colors.onBrand} />}
                <Text style={[styles.tagText, { color: colors.onBrand }]}>Assumir</Text>
              </Pressable>
            ) : null}
            <Tag label={STATUS_LABELS[t.status]} tone={STATUS_TONE[t.status]} onPress={attend ? pickStatus : undefined} a11y="Situação" />
            <Tag label={PRIORITY_LABELS[t.priority]} tone={{ bg: '#ffffff', fg: colors.text, line: PRIORITY_COLORS[t.priority] }} dot={PRIORITY_COLORS[t.priority]} onPress={attend ? pickPriority : undefined} a11y="Prioridade" />
            <Tag
              label={t.assigned_to ? t.assigned_to.name.split(' ')[0] : 'Sem responsável'}
              tone={{ bg: colors.surfaceMuted, fg: colors.info, line: colors.surfaceMuted }}
              avatar={t.assigned_to ? <PersonAvatar name={t.assigned_to.name} photo={t.assigned_to.photo} size={18} /> : undefined}
              onPress={attend ? pickAgent : undefined}
              a11y="Responsável"
            />
          </ScrollView>
        ) : null}
      </View>

      <ScrollView
        style={{ flex: 1 }}
        contentContainerStyle={styles.content}
        keyboardShouldPersistTaps="handled"
        refreshControl={<RefreshControl refreshing={detail.refreshing} onRefresh={detail.reload} tintColor={colors.brand} colors={[colors.brand]} />}
      >
        <OfflineBanner staleAt={copy.staleAt} waiting={outbox.waiting} noun={['envio guardado', 'envios guardados']} />
        {detail.loading ? (
          <Loading />
        ) : detail.error ? (
          <ErrorBox error={detail.error} onRetry={detail.reload} />
        ) : t && d ? (
          <>
            <View style={styles.who}>
              <PersonAvatar name={t.requester.name ?? 'Quem pediu'} size={38} />
              <View style={{ flex: 1 }}>
                <Text style={styles.whoName} numberOfLines={1}>{t.requester.name ?? 'Quem pediu'}</Text>
                <Text style={styles.whoSub} numberOfLines={1}>
                  {channel === 'equipe' ? 'aberto pela equipe' : `pediu pelo ${CHANNEL_LABELS[channel]}`} · {when(t.created_at)}
                </Text>
              </View>
              {phone ? <Round icon="call" label="Ligar" onPress={() => void Linking.openURL(`tel:${phone}`)} /> : null}
              {wa ? <Round icon="logo-whatsapp" label="WhatsApp" green onPress={() => void Linking.openURL(wa)} /> : null}
              {t.requester.email ? <Round icon="mail" label="E-mail" onPress={() => void Linking.openURL(`mailto:${t.requester.email}?subject=${encodeURIComponent(t.protocol)}`)} /> : null}
            </View>

            <Bubble message={{ id: 0, author: t.requester.name ?? 'Quem pediu', from_team: false, message: t.message, internal: false, created_at: t.created_at, attachments: d.opening_attachments ?? [] }} onOpen={open} />
            {d.messages.map((m) => (
              <Bubble key={m.id} message={m} onOpen={open} />
            ))}
            {saved.map((item) => (
              <SavedBubble key={item.id} item={item} onPress={() => void savedAction(item.id, item.error !== null)} />
            ))}

            {d.events.length > 0 ? (
              <>
                <Pressable onPress={() => setHistory((h) => !h)} accessibilityRole="button" accessibilityState={{ expanded: history }} style={styles.historyToggle} hitSlop={6}>
                  <Ionicons name="time-outline" size={14} color={colors.brand} />
                  <Text style={styles.historyText}>{history ? 'Esconder histórico' : `Ver histórico (${d.events.length})`}</Text>
                </Pressable>
                {history ? (
                  <View style={styles.history}>
                    {d.events.slice(0, 15).map((e, i) => (
                      <Text key={i} style={styles.event}>
                        {when(e.created_at)} · {e.author}: {e.label}
                        {e.new ? ` → ${e.new}` : ''}
                      </Text>
                    ))}
                  </View>
                ) : null}
              </>
            ) : null}
          </>
        ) : null}
      </ScrollView>

      {t && d ? (
        attend ? (
          <View style={[styles.composer, { paddingBottom: Math.max(insets.bottom, space[3]) }]}>
            <View style={styles.modes}>
              <Mode label="Responder" on={!internal} onPress={() => setInternal(false)} />
              <Mode label="Nota interna" on={internal} note onPress={() => setInternal(true)} />
              <View style={{ flex: 1 }} />
              {(options.data?.templates.length ?? 0) > 0 && !internal ? (
                <Pressable onPress={useTemplate} accessibilityRole="button" accessibilityLabel="Resposta rápida" style={styles.quick} hitSlop={6}>
                  <Ionicons name="flash-outline" size={14} color={colors.brand} />
                  <Text style={styles.quickText}>Rápida</Text>
                </Pressable>
              ) : null}
              {!internal && !final ? (
                <Pressable onPress={() => void send(true)} disabled={busy !== null} accessibilityRole="button" accessibilityLabel="Enviar e resolver" style={styles.resolve}>
                  {busy === 'resolve' ? <ActivityIndicator size="small" color={colors.success} /> : <Ionicons name="checkmark-done" size={14} color={colors.success} />}
                  <Text style={styles.resolveText}>Resolver</Text>
                </Pressable>
              ) : null}
            </View>
            {photos.length > 0 ? (
              <View style={styles.thumbs}>
                {photos.map((p, i) => (
                  <Pressable key={p.uri} onPress={() => setPhotos((cur) => cur.filter((_, j) => j !== i))} accessibilityRole="button" accessibilityLabel={`Tirar a foto ${i + 1}`}>
                    <Image source={{ uri: p.uri }} style={styles.thumb} />
                    <View style={styles.thumbX}>
                      <Ionicons name="close" size={12} color={colors.onBrand} />
                    </View>
                  </Pressable>
                ))}
              </View>
            ) : null}
            <View style={styles.inputRow}>
              <Pressable onPress={() => void addPhotos('camera')} accessibilityRole="button" accessibilityLabel="Tirar foto" hitSlop={6} style={styles.iconBtn}>
                <Ionicons name="camera-outline" size={24} color={colors.accent} />
              </Pressable>
              <Pressable onPress={() => void addPhotos('library')} accessibilityRole="button" accessibilityLabel="Escolher fotos" hitSlop={6} style={styles.iconBtn}>
                <Ionicons name="image-outline" size={23} color={colors.accent} />
              </Pressable>
              <TextInput
                value={text}
                onChangeText={setText}
                multiline
                placeholder={internal ? 'Só a equipe vê esta nota' : `Resposta para ${t.requester.name?.split(' ')[0] ?? 'quem pediu'}`}
                placeholderTextColor={colors.faint}
                style={[styles.input, internal && styles.inputNote]}
                accessibilityLabel={internal ? 'Nota interna' : 'Resposta'}
              />
              <Pressable onPress={() => void send(false)} disabled={busy !== null} accessibilityRole="button" accessibilityLabel={internal ? 'Salvar nota' : 'Enviar resposta'} style={[styles.send, internal && styles.sendNote, busy !== null && { opacity: 0.6 }]}>
                {busy === 'send' ? <ActivityIndicator color={colors.onBrand} /> : <Ionicons name={internal ? 'lock-closed' : 'send'} size={18} color={colors.onBrand} />}
              </Pressable>
            </View>
          </View>
        ) : (
          <View style={[styles.watch, { paddingBottom: Math.max(insets.bottom, space[3]) }]}>
            <Ionicons name="eye-outline" size={16} color={colors.muted} />
            <Text style={styles.watchText}>Você acompanha este chamado. Responder e mudar a situação é com a equipe de atendimento.</Text>
          </View>
        )
      ) : null}
    </KeyboardAvoidingView>
  );
}

type TagTone = { bg: string; fg: string; line: string };
const STATUS_TONE: Record<TicketStatus, TagTone> = {
  open: { bg: colors.surfaceMuted, fg: colors.info, line: '#d6d9d6' },
  in_progress: { bg: colors.warningSoft, fg: colors.warning, line: '#f0dfa5' },
  waiting_customer: { bg: colors.surfaceMuted, fg: colors.info, line: '#d6d9d6' },
  resolved: { bg: colors.successSoft, fg: colors.success, line: '#bfe5cd' },
  closed: { bg: colors.surfaceMuted, fg: colors.muted, line: '#d6d9d6' },
};

/** Selo do topo; com onPress mostra a setinha e abre a escolha. */
function Tag({ label, tone, onPress, a11y, dot, avatar }: { label: string; tone: TagTone; onPress?: () => void; a11y: string; dot?: string; avatar?: React.ReactNode }) {
  return (
    <Pressable onPress={onPress} disabled={!onPress} accessibilityRole={onPress ? 'button' : 'text'} accessibilityLabel={`${a11y}: ${label}${onPress ? ', tocar para mudar' : ''}`} style={[styles.tag, { backgroundColor: tone.bg, borderColor: tone.line }]}>
      {dot ? <View style={[styles.dot, { backgroundColor: dot }]} /> : null}
      {avatar}
      <Text style={[styles.tagText, { color: tone.fg }]}>{label}</Text>
      {onPress ? <Ionicons name="chevron-down" size={11} color={tone.fg} /> : null}
    </Pressable>
  );
}

function Round({ icon, label, onPress, green }: { icon: ComponentProps<typeof Ionicons>['name']; label: string; onPress: () => void; green?: boolean }) {
  return (
    <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={label} hitSlop={4} style={[styles.round, green && { backgroundColor: colors.successSoft }]}>
      <Ionicons name={icon} size={17} color={green ? colors.success : colors.brand} />
    </Pressable>
  );
}

function Mode({ label, on, note, onPress }: { label: string; on: boolean; note?: boolean; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} accessibilityRole="radio" accessibilityState={{ selected: on }} style={[styles.mode, on && (note ? styles.modeNote : styles.modeOn)]}>
      {note ? <Ionicons name="lock-closed" size={11} color={on ? colors.warning : colors.muted} /> : null}
      <Text style={[styles.modeText, on && { color: note ? colors.warning : colors.onDark }]}>{label}</Text>
    </Pressable>
  );
}

/** Resposta guardada no celular, esperando o sinal (ou recusada pelo ERP, com o motivo). */
function SavedBubble({ item, onPress }: { item: OutboxItem; onPress: () => void }) {
  const p = item.payload as AnswerPayload;
  return (
    <Pressable onPress={onPress} accessibilityRole="button" style={[styles.saved, item.error ? styles.savedError : null]}>
      <View style={styles.savedHead}>
        <Ionicons name={item.error ? 'alert-circle' : 'cloud-upload-outline'} size={15} color={item.error ? colors.danger : colors.warning} />
        <Text style={[styles.savedTitle, item.error ? { color: colors.danger } : null]}>
          {item.error ? `Não enviada: ${item.error}` : 'Guardada no celular, vai quando o sinal voltar'}
        </Text>
      </View>
      <Text style={styles.body}>{p.message}</Text>
      {item.files.length > 0 ? <Text style={styles.time}>{item.files.length} foto(s)</Text> : null}
    </Pressable>
  );
}

function Bubble({ message: m, onOpen }: { message: Message; onOpen: (url: string, name: string) => void }) {
  const team = m.from_team && !m.internal;
  return (
    <View style={[styles.bubble, m.internal ? styles.bubbleNote : team ? styles.bubbleTeam : styles.bubbleRequester]}>
      {m.internal ? (
        <View style={styles.noteHead}>
          <Ionicons name="lock-closed" size={11} color={colors.warning} />
          <Text style={[styles.author, { color: colors.warning }]}>Nota interna · {m.author}</Text>
        </View>
      ) : team ? (
        <Text style={[styles.author, { color: colors.warning }]}>{m.author}</Text>
      ) : null}
      <Text style={styles.body}>{m.message}</Text>
      {m.attachments.map((a) => (
        <Pressable key={a.url} onPress={() => onOpen(a.url, a.name)} accessibilityRole="button" accessibilityLabel={`Abrir ${a.name}`} style={styles.file}>
          <Ionicons name={/\.(jpe?g|png|webp|gif|heic)$/i.test(a.name) ? 'image' : 'document-attach'} size={16} color={colors.accent} />
          <Text style={styles.attachment} numberOfLines={1}>
            {a.name}
          </Text>
        </Pressable>
      ))}
      <Text style={styles.time}>{when(m.created_at)}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: colors.canvas },
  header: { backgroundColor: colors.surface, borderBottomWidth: 1, borderBottomColor: colors.border, paddingHorizontal: space[3], paddingBottom: space[3], gap: space[3] },
  headRow: { flexDirection: 'row', alignItems: 'center', gap: space[2] },
  title: { fontFamily: fonts.bold, fontSize: 16.5, color: colors.text },
  sub: { fontFamily: fonts.regular, fontSize: 12.5, color: colors.muted },
  timer: { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: colors.accentSoft, borderRadius: radius.pill, paddingHorizontal: 10, paddingVertical: 6 },
  timerText: { fontFamily: fonts.semibold, fontSize: 13, color: colors.warning, fontVariant: ['tabular-nums'] },
  tags: { gap: 6, paddingLeft: 2, paddingRight: space[3] },
  tag: { flexDirection: 'row', alignItems: 'center', gap: 5, borderRadius: radius.pill, borderWidth: 1, borderColor: 'transparent', paddingHorizontal: 10, height: 30 },
  tagLate: { backgroundColor: colors.danger },
  tagTake: { backgroundColor: colors.brand },
  tagText: { fontFamily: fonts.semibold, fontSize: 12.5 },
  dot: { width: 8, height: 8, borderRadius: 4 },
  content: { padding: space[4], gap: space[2], paddingBottom: space[5] },
  who: { flexDirection: 'row', alignItems: 'center', gap: space[3], backgroundColor: colors.surface, borderRadius: radius.lg, borderWidth: 1, borderColor: colors.border, paddingVertical: space[2] + 2, paddingHorizontal: space[3], marginBottom: space[2] },
  whoName: { fontFamily: fonts.semibold, fontSize: 15, color: colors.text },
  whoSub: { fontFamily: fonts.regular, fontSize: 12, color: colors.muted },
  round: { width: 36, height: 36, borderRadius: 18, backgroundColor: colors.accentSoft, alignItems: 'center', justifyContent: 'center' },
  bubble: { borderRadius: 16, paddingVertical: 10, paddingHorizontal: 12, maxWidth: '86%', gap: 3 },
  bubbleRequester: { alignSelf: 'flex-start', backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, borderBottomLeftRadius: 4 },
  // Resposta da equipe em dourado-claro; nota interna no centro, tracejada em amarelo (prévia aprovada em 27/11).
  bubbleTeam: { alignSelf: 'flex-end', backgroundColor: colors.accentSoft, borderWidth: 1, borderColor: colors.accentLine, borderBottomRightRadius: 4 },
  bubbleNote: { alignSelf: 'center', maxWidth: '94%', width: '94%', backgroundColor: colors.warningSoft, borderWidth: 1, borderStyle: 'dashed', borderColor: '#d9b54a', borderRadius: radius.md },
  noteHead: { flexDirection: 'row', alignItems: 'center', gap: 4 },
  author: { fontFamily: fonts.semibold, fontSize: 12, color: colors.muted },
  body: { fontFamily: fonts.regular, fontSize: 15, lineHeight: 21, color: colors.text },
  file: { flexDirection: 'row', alignItems: 'center', gap: 5, paddingVertical: 3 },
  attachment: { flexShrink: 1, fontFamily: fonts.medium, fontSize: 13, color: colors.text, textDecorationLine: 'underline' },
  time: { fontFamily: fonts.regular, fontSize: 11, color: colors.faint, alignSelf: 'flex-end' },
  saved: { alignSelf: 'flex-end', maxWidth: '86%', borderRadius: 16, borderWidth: 1, borderStyle: 'dashed', borderColor: colors.warning, backgroundColor: colors.warningSoft, padding: space[3], gap: space[1] },
  savedError: { borderColor: colors.danger, backgroundColor: colors.dangerSoft },
  savedHead: { flexDirection: 'row', alignItems: 'center', gap: space[1] },
  savedTitle: { flex: 1, fontFamily: fonts.semibold, fontSize: 12, color: colors.warning },
  historyToggle: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 5, marginTop: space[2], paddingVertical: space[1] },
  historyText: { fontFamily: fonts.semibold, fontSize: 13, color: colors.brand },
  history: { backgroundColor: colors.surface, borderRadius: radius.md, borderWidth: 1, borderColor: colors.border, padding: space[3] },
  event: { fontFamily: fonts.regular, fontSize: 13, color: colors.muted, paddingVertical: 3 },
  composer: { backgroundColor: colors.surface, borderTopWidth: 1, borderTopColor: colors.border, paddingHorizontal: space[3], paddingTop: space[2], gap: space[2], shadowColor: colors.sidebar, shadowOpacity: 0.06, shadowRadius: 12, shadowOffset: { width: 0, height: -4 }, elevation: 6 },
  modes: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  mode: { flexDirection: 'row', alignItems: 'center', gap: 4, borderRadius: radius.pill, paddingHorizontal: 11, paddingVertical: 5, backgroundColor: colors.surfaceMuted },
  modeOn: { backgroundColor: colors.sidebar },
  modeNote: { backgroundColor: colors.warningSoft, borderWidth: 1, borderColor: '#e6cf86' },
  modeText: { fontFamily: fonts.semibold, fontSize: 12.5, color: colors.muted },
  quick: { flexDirection: 'row', alignItems: 'center', gap: 3, paddingHorizontal: 6, paddingVertical: 5 },
  quickText: { fontFamily: fonts.semibold, fontSize: 12.5, color: colors.brand },
  resolve: { flexDirection: 'row', alignItems: 'center', gap: 4, borderRadius: radius.pill, paddingHorizontal: 10, paddingVertical: 5, backgroundColor: colors.successSoft },
  resolveText: { fontFamily: fonts.semibold, fontSize: 12.5, color: colors.success },
  thumbs: { flexDirection: 'row', flexWrap: 'wrap', gap: space[2] },
  thumb: { width: 52, height: 52, borderRadius: radius.sm, backgroundColor: colors.surfaceMuted },
  thumbX: { position: 'absolute', top: -5, right: -5, width: 20, height: 20, borderRadius: 10, backgroundColor: colors.sidebar, alignItems: 'center', justifyContent: 'center' },
  inputRow: { flexDirection: 'row', alignItems: 'flex-end', gap: 6 },
  iconBtn: { height: 42, justifyContent: 'center', paddingHorizontal: 2 },
  input: { flex: 1, minHeight: 42, maxHeight: 130, borderRadius: 21, borderWidth: 1, borderColor: '#dfe2df', backgroundColor: colors.canvas, paddingHorizontal: 14, paddingTop: 11, paddingBottom: 11, fontFamily: fonts.regular, fontSize: 15, color: colors.text },
  inputNote: { backgroundColor: colors.warningSoft, borderColor: '#e6cf86' },
  send: { width: 42, height: 42, borderRadius: 21, backgroundColor: colors.brand, alignItems: 'center', justifyContent: 'center' },
  sendNote: { backgroundColor: colors.warning },
  watch: { flexDirection: 'row', alignItems: 'center', gap: space[2], backgroundColor: colors.surface, borderTopWidth: 1, borderTopColor: colors.border, paddingHorizontal: space[4], paddingTop: space[3] },
  watchText: { flex: 1, fontFamily: fonts.regular, fontSize: 13, color: colors.muted },
});
