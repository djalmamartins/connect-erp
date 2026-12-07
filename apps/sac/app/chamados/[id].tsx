import Ionicons from '@expo/vector-icons/Ionicons';
import { useLocalSearchParams } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { Image, Linking, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { ApiError, type UploadFile } from '../../src/api/client';
import type { Message, TicketPriority, TicketStatus } from '../../src/api/sac';
import { useAuth } from '../../src/auth/AuthContext';
import { authorLabel, CHANNEL_LABELS, channelOf, dueText, isFinal, PRIORITY_LABELS, priorityTone, STATUS_LABELS, statusTone, when } from '../../src/lib/tickets';
import { MAX_PHOTOS, openAttachment, pickPhotos, type PhotoSource } from '../../src/lib/files';
import { useOutbox } from '../../src/lib/OutboxContext';
import type { OutboxItem } from '../../src/lib/outbox';
import { ticketRef, useCopy, type AnswerPayload } from '../../src/lib/sacOffline';
import { useResource } from '../../src/lib/useResource';
import { clock, useTimer } from '../../src/lib/useTimer';
import { colors, fonts, radius, space } from '../../src/theme';
import { Badge } from '../../src/ui/Badge';
import { dialog } from '../../src/ui/Dialog';
import { Button, Card, ErrorBox, Loading, Screen } from '../../src/ui/kit';
import { OfflineBanner } from '../../src/ui/OfflineBanner';

const STATUSES: TicketStatus[] = ['open', 'in_progress', 'waiting_customer', 'resolved', 'closed'];
const PRIORITIES: TicketPriority[] = ['low', 'medium', 'high', 'urgent'];

function isFinalStatus(status: TicketStatus | undefined): boolean {
  return status !== undefined && isFinal(status);
}

/** Um chamado do SAC: dados, conversa (com notas internas), resposta, assumir, situação, prioridade e responsável. */
export default function Chamado() {
  const { api, me } = useAuth();
  const { id } = useLocalSearchParams<{ id: string }>();
  const ticketId = Number(id);
  const outbox = useOutbox();
  const copy = useCopy();
  // Sem internet, o chamado abre com a cópia guardada no celular (ADR 0789).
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
      // Sem sinal, a resposta e as fotos ficam guardadas no celular e vão sozinhas depois, sem repetir (ADR 0789).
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

  const mine = t?.assigned_to?.id === me?.id;
  const attend = d?.can_attend ?? false;

  return (
    <Screen title={t?.subject ?? 'Chamado'} subtitle={t ? [t.protocol, t.condominium?.name, t.unit?.label].filter(Boolean).join(' · ') : undefined} back refreshing={detail.refreshing} onRefresh={detail.reload}>
      <OfflineBanner staleAt={copy.staleAt} waiting={outbox.waiting} noun={['envio guardado', 'envios guardados']} />
      {detail.loading ? (
        <Loading />
      ) : detail.error ? (
        <ErrorBox error={detail.error} onRetry={detail.reload} />
      ) : t && d ? (
        <>
          <Card style={t.late ? styles.lateCard : undefined}>
            <View style={styles.badges}>
              <Badge tone={statusTone(t.status)} label={STATUS_LABELS[t.status]} />
              <Badge tone={priorityTone(t.priority)} label={PRIORITY_LABELS[t.priority]} />
              {t.late ? <Badge tone="danger" label="Atrasado" /> : null}
            </View>
            {t.requester.name ? <Text style={styles.who}>Quem pediu: {t.requester.name}</Text> : null}
            <View style={styles.due}>
              <Ionicons name={t.late ? 'alarm' : 'time-outline'} size={15} color={t.late ? colors.danger : colors.muted} />
              <Text style={[styles.meta, t.late && { color: colors.danger, fontFamily: fonts.semibold }]}>{dueText(t)}</Text>
            </View>
            <Text style={styles.meta}>Responsável: {t.assigned_to ? t.assigned_to.name : 'ninguém ainda'}</Text>
            {t.requester.phone || t.requester.email ? (
              <View style={styles.contact}>
                {t.requester.phone ? (
                  <Pressable onPress={() => void Linking.openURL(`tel:${t.requester.phone}`)} accessibilityRole="button" style={styles.chip}>
                    <Ionicons name="call-outline" size={15} color={colors.brandStrong} />
                    <Text style={styles.chipText}>Ligar</Text>
                  </Pressable>
                ) : null}
                {t.requester.email ? (
                  <Pressable onPress={() => void Linking.openURL(`mailto:${t.requester.email}?subject=${encodeURIComponent(t.protocol)}`)} accessibilityRole="button" style={styles.chip}>
                    <Ionicons name="mail-outline" size={15} color={colors.brandStrong} />
                    <Text style={styles.chipText}>E-mail</Text>
                  </Pressable>
                ) : null}
              </View>
            ) : null}
          </Card>

          {attend ? (
            <View style={styles.actions}>
              {!mine && !isFinal(t.status) ? <Button title="Assumir" onPress={() => void act('take', () => api.take(ticketId), 'Chamado é seu agora')} busy={busy === 'take'} /> : null}
              <View style={styles.actionRow}>
                <Pill icon="swap-horizontal" label="Situação" onPress={pickStatus} />
                <Pill icon="flag-outline" label="Prioridade" onPress={pickPriority} />
                <Pill icon="person-add-outline" label="Passar" onPress={pickAgent} />
              </View>
            </View>
          ) : null}

          <Text style={styles.section}>Conversa</Text>
          <Text style={styles.sys}>
            {channelOf(t) === 'equipe' ? 'Aberto pela equipe' : `Aberto pelo ${CHANNEL_LABELS[channelOf(t)]}`} · {when(t.created_at)}
          </Text>
          <Bubble message={{ id: 0, author: t.requester.name ?? 'Quem pediu', from_team: false, message: t.message, internal: false, created_at: t.created_at, attachments: d.opening_attachments ?? [] }} onOpen={open} />
          {d.messages.map((m) => (
            <Bubble key={m.id} message={m} onOpen={open} />
          ))}
          {saved.map((item) => (
            <SavedBubble key={item.id} item={item} onPress={() => void savedAction(item.id, item.error !== null)} />
          ))}

          {attend ? (
            <Card>
              <View style={styles.toggle}>
                <Pressable onPress={() => setInternal(false)} style={[styles.seg, !internal && styles.segOn]} accessibilityRole="radio" accessibilityState={{ selected: !internal }}>
                  <Text style={[styles.segText, !internal && styles.segTextOn]}>Responder</Text>
                </Pressable>
                <Pressable onPress={() => setInternal(true)} style={[styles.seg, internal && styles.segNote]} accessibilityRole="radio" accessibilityState={{ selected: internal }}>
                  <Text style={[styles.segText, internal && { color: colors.warning }]}>Nota interna</Text>
                </Pressable>
              </View>
              {!isFinal(t.status) ? (
                <View style={styles.timer}>
                  <Ionicons name={timer.running ? 'stopwatch' : 'stopwatch-outline'} size={16} color={timer.running ? colors.accent : colors.faint} />
                  <Text style={styles.timerText} accessibilityLabel={`Tempo dedicado ${clock(timer.seconds)}`}>
                    {clock(timer.seconds)}
                  </Text>
                  <Pressable onPress={timer.toggle} accessibilityRole="button" hitSlop={8}>
                    <Text style={styles.chipText}>{timer.running ? 'Pausar' : 'Continuar'}</Text>
                  </Pressable>
                  <Pressable onPress={timer.reset} accessibilityRole="button" hitSlop={8}>
                    <Text style={[styles.chipText, { color: colors.muted }]}>Zerar</Text>
                  </Pressable>
                </View>
              ) : null}
              <TextInput
                value={text}
                onChangeText={setText}
                multiline
                placeholder={internal ? 'Só a equipe vê esta nota' : 'Resposta para quem pediu'}
                placeholderTextColor={colors.faint}
                style={[styles.input, internal && { backgroundColor: colors.warningSoft }]}
                accessibilityLabel={internal ? 'Nota interna' : 'Resposta'}
              />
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
              <View style={styles.photoRow}>
                <Pressable onPress={() => void addPhotos('camera')} style={styles.template} accessibilityRole="button" accessibilityLabel="Tirar foto">
                  <Ionicons name="camera-outline" size={16} color={colors.accent} />
                  <Text style={styles.chipText}>Câmera</Text>
                </Pressable>
                <Pressable onPress={() => void addPhotos('library')} style={styles.template} accessibilityRole="button" accessibilityLabel="Escolher fotos">
                  <Ionicons name="images-outline" size={16} color={colors.accent} />
                  <Text style={styles.chipText}>Fotos</Text>
                </Pressable>
              </View>
              {(options.data?.templates.length ?? 0) > 0 && !internal ? (
                <Pressable onPress={useTemplate} style={styles.template} accessibilityRole="button">
                  <Ionicons name="flash-outline" size={15} color={colors.brandStrong} />
                  <Text style={styles.chipText}>Resposta rápida</Text>
                </Pressable>
              ) : null}
              <View style={{ gap: space[2], marginTop: space[3] }}>
                <Button title={internal ? 'Salvar nota' : 'Enviar resposta'} onPress={() => void send(false)} busy={busy === 'send'} />
                {!internal && !isFinal(t.status) ? <Button title="Enviar e resolver" variant="secondary" onPress={() => void send(true)} busy={busy === 'resolve'} /> : null}
              </View>
            </Card>
          ) : (
            <Card>
              <Text style={styles.meta}>Você acompanha este chamado. Responder e mudar a situação é com a equipe de atendimento.</Text>
            </Card>
          )}

          {d.events.length > 0 ? (
            <>
              <Text style={styles.section}>Histórico</Text>
              <Card>
                {d.events.slice(0, 15).map((e, i) => (
                  <Text key={i} style={styles.event}>
                    {when(e.created_at)} · {e.author}: {e.label}
                    {e.new ? ` → ${e.new}` : ''}
                  </Text>
                ))}
              </Card>
            </>
          ) : null}
        </>
      ) : null}
    </Screen>
  );
}

function Pill({ icon, label, onPress }: { icon: React.ComponentProps<typeof Ionicons>['name']; label: string; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} style={styles.pill} accessibilityRole="button" accessibilityLabel={label}>
      <Ionicons name={icon} size={16} color={colors.brandStrong} />
      <Text style={styles.chipText}>{label}</Text>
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
      <Text style={styles.savedText}>{p.message}</Text>
      {item.files.length > 0 ? <Text style={styles.meta}>{item.files.length} foto(s)</Text> : null}
    </Pressable>
  );
}

function Bubble({ message: m, onOpen }: { message: Message; onOpen: (url: string, name: string) => void }) {
  const team = m.from_team || m.internal;
  return (
    <View style={[styles.bubble, team ? styles.bubbleTeam : styles.bubbleRequester, m.internal && styles.bubbleNote]}>
      <Text style={[styles.author, m.internal && { color: colors.warning }]}>{authorLabel(m)}</Text>
      <Text style={styles.body}>{m.message}</Text>
      {m.attachments.map((a) => (
        <Pressable key={a.url} onPress={() => onOpen(a.url, a.name)} accessibilityRole="button" accessibilityLabel={`Abrir ${a.name}`} style={styles.file}>
          <Ionicons name={/\.(jpe?g|png|webp|gif)$/i.test(a.name) ? 'image-outline' : 'document-attach-outline'} size={15} color={colors.accent} />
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
  saved: { alignSelf: 'flex-end', maxWidth: '88%', borderRadius: radius.lg, borderWidth: 1, borderStyle: 'dashed', borderColor: colors.warning, backgroundColor: colors.warningSoft, padding: space[3], gap: space[1] },
  savedError: { borderColor: colors.danger, backgroundColor: colors.dangerSoft },
  savedHead: { flexDirection: 'row', alignItems: 'center', gap: space[1] },
  savedTitle: { flex: 1, fontFamily: fonts.semibold, fontSize: 12, color: colors.warning },
  savedText: { fontFamily: fonts.regular, fontSize: 15, color: colors.text },
  lateCard: { borderColor: colors.danger, borderLeftWidth: 4 },
  badges: { flexDirection: 'row', flexWrap: 'wrap', gap: space[2] },
  who: { fontFamily: fonts.semibold, fontSize: 15, color: colors.text, marginTop: space[3] },
  timer: { flexDirection: 'row', alignItems: 'center', gap: space[3], marginBottom: space[2] },
  timerText: { fontFamily: fonts.semibold, fontSize: 15, color: colors.text, fontVariant: ['tabular-nums'], minWidth: 52 },
  meta: { fontFamily: fonts.regular, fontSize: 14, color: colors.muted, marginTop: 4 },
  due: { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 4 },
  contact: { flexDirection: 'row', gap: space[2], marginTop: space[3] },
  chip: { flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: space[3], height: 32, borderRadius: radius.pill, backgroundColor: colors.brandSoft },
  chipText: { fontFamily: fonts.semibold, fontSize: 13, color: colors.brandStrong },
  actions: { gap: space[2] },
  actionRow: { flexDirection: 'row', gap: space[2] },
  pill: { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 4, height: 40, borderRadius: radius.md, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border },
  section: { fontFamily: fonts.semibold, fontSize: 13, color: colors.muted, textTransform: 'uppercase', letterSpacing: 0.6, marginTop: space[2] },
  bubble: { borderRadius: radius.lg, padding: space[3], maxWidth: '88%', gap: 4 },
  bubbleRequester: { alignSelf: 'flex-start', backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, borderBottomLeftRadius: 4 },
  // Resposta da equipe em dourado-claro; nota interna no centro, tracejada em amarelo (prévia aprovada em 27/11).
  bubbleTeam: { alignSelf: 'flex-end', backgroundColor: colors.accentSoft, borderWidth: 1, borderColor: colors.accentLine, borderBottomRightRadius: 4 },
  bubbleNote: { alignSelf: 'center', maxWidth: '94%', backgroundColor: colors.warningSoft, borderWidth: 1, borderStyle: 'dashed', borderColor: '#d9b54a', borderRadius: radius.md, borderBottomRightRadius: radius.md },
  author: { fontFamily: fonts.semibold, fontSize: 12, color: colors.muted },
  sys: { alignSelf: 'center', fontFamily: fonts.medium, fontSize: 12, color: colors.muted, backgroundColor: '#e6e8e6', borderRadius: radius.pill, paddingHorizontal: space[3], paddingVertical: 3, overflow: 'hidden' },
  body: { fontFamily: fonts.regular, fontSize: 15, lineHeight: 21, color: colors.text },
  attachment: { flexShrink: 1, fontFamily: fonts.medium, fontSize: 13, color: colors.text, textDecorationLine: 'underline' },
  file: { flexDirection: 'row', alignItems: 'center', gap: 4, paddingVertical: 2 },
  thumbs: { flexDirection: 'row', flexWrap: 'wrap', gap: space[2], marginTop: space[3] },
  thumb: { width: 60, height: 60, borderRadius: radius.sm, backgroundColor: colors.surfaceMuted },
  thumbX: { position: 'absolute', top: -5, right: -5, width: 20, height: 20, borderRadius: 10, backgroundColor: colors.sidebar, alignItems: 'center', justifyContent: 'center' },
  photoRow: { flexDirection: 'row', gap: space[4] },
  time: { fontFamily: fonts.regular, fontSize: 11, color: colors.faint, alignSelf: 'flex-end' },
  toggle: { flexDirection: 'row', backgroundColor: colors.surfaceMuted, borderRadius: radius.md, padding: 3, marginBottom: space[3] },
  seg: { flex: 1, height: 34, alignItems: 'center', justifyContent: 'center', borderRadius: radius.sm },
  segOn: { backgroundColor: colors.surface },
  segNote: { backgroundColor: colors.surface },
  segText: { fontFamily: fonts.semibold, fontSize: 14, color: colors.muted },
  segTextOn: { color: colors.brandStrong },
  input: { minHeight: 110, textAlignVertical: 'top', borderWidth: 1, borderColor: colors.border, borderRadius: radius.md, padding: space[3], fontFamily: fonts.regular, fontSize: 15, color: colors.text },
  template: { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: space[2], alignSelf: 'flex-start' },
  event: { fontFamily: fonts.regular, fontSize: 13, color: colors.muted, paddingVertical: 3 },
});
