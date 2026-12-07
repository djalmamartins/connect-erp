import Ionicons from '@expo/vector-icons/Ionicons';
import { router } from 'expo-router';
import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { ActivityIndicator, Image, Keyboard, Pressable, StyleSheet, Switch, Text, TextInput, View, type TextInputProps } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { ApiError, type UploadFile } from '../../src/api/client';
import type { NewTicket, OpenedTicket, TicketPriority } from '../../src/api/sac';
import { useAuth } from '../../src/auth/AuthContext';
import { CHANNEL_LABELS, NEW_CHANNELS, newTicketProblem, PRIORITY_COLORS, PRIORITY_LABELS } from '../../src/lib/tickets';
import { applyMask } from '../../src/lib/masks';
import { MAX_PHOTOS, pickPhotos, type PhotoSource } from '../../src/lib/files';
import { useOutbox } from '../../src/lib/OutboxContext';
import { useCopy } from '../../src/lib/sacOffline';
import { useResource } from '../../src/lib/useResource';
import { colors, fonts, radius, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Card, ErrorBox, Loading, Screen } from '../../src/ui/kit';
import { TAB_BAR_HEIGHT } from '../../src/ui/FloatingTabBar';
import { OfflineBanner } from '../../src/ui/OfflineBanner';

type Channel = NewTicket['channel'];
const PRIORITIES: TicketPriority[] = ['low', 'medium', 'high', 'urgent'];

/**
 * Novo chamado: a equipe registra o pedido de quem ligou, mandou WhatsApp para o número da Connect
 * ou veio ao escritório (POST /api/v1/sac/tickets, ADR 0661). O protocolo SAC sai ao salvar.
 * Visual da ADR 0792: três blocos (Onde, Quem pediu, O pedido), unidades em botões, prioridade com cor e a barra
 * "Fica comigo / Abrir chamado" presa acima das abas (some com o teclado aberto).
 */
export default function Novo() {
  const { api, me } = useAuth();
  const outbox = useOutbox();
  // Sem internet, as listas vêm da cópia guardada no celular (ADR 0791).
  const copy = useCopy();
  const options = useResource(() => copy.withCopy('options', () => api.options()), []);
  const [condominium, setCondominium] = useState<{ id: number; name: string } | null>(null);
  const [unit, setUnit] = useState<{ id: number; label: string } | null>(null);
  const units = useResource(() => (condominium ? copy.withCopy(`units:${condominium.id}`, () => api.units(condominium.id)) : Promise.resolve([])), [condominium?.id]);
  const [channel, setChannel] = useState<Channel>('telefone');
  const [name, setName] = useState('');
  const [phone, setPhone] = useState('');
  const [email, setEmail] = useState('');
  const [subject, setSubject] = useState('');
  const [message, setMessage] = useState('');
  const [priority, setPriority] = useState<TicketPriority>('medium');
  const [assignMe, setAssignMe] = useState(true);
  const [busy, setBusy] = useState(false);
  const [photos, setPhotos] = useState<UploadFile[]>([]);
  const [moreUnits, setMoreUnits] = useState(false);
  const insets = useSafeAreaInsets();
  // A barra de Abrir chamado some com o teclado aberto, para não cobrir o campo.
  const [keyboard, setKeyboard] = useState(false);
  useEffect(() => {
    const show = Keyboard.addListener('keyboardDidShow', () => setKeyboard(true));
    const hide = Keyboard.addListener('keyboardDidHide', () => setKeyboard(false));
    return () => {
      show.remove();
      hide.remove();
    };
  }, []);

  async function addPhotos(source: PhotoSource) {
    const picked = await pickPhotos(source, MAX_PHOTOS - photos.length);
    if (picked.length > 0) setPhotos((cur) => [...cur, ...picked].slice(0, MAX_PHOTOS));
  }

  const reset = () => {
    setUnit(null);
    setName('');
    setPhone('');
    setEmail('');
    setSubject('');
    setMessage('');
    setPriority('medium');
    setPhotos([]);
  };

  async function save() {
    const problem = newTicketProblem({ condominium_id: condominium?.id ?? null, requester_name: name, requester_phone: phone, requester_email: email, subject, message });
    if (problem) {
      await dialog.notice({ title: 'Falta um dado', message: problem, tone: 'info' });
      return;
    }
    setBusy(true);
    try {
      const input = {
        condominium_id: condominium!.id,
        unit_id: unit?.id ?? null,
        requester_name: name.trim(),
        requester_phone: phone.trim(),
        requester_email: email.trim(),
        channel,
        subject: subject.trim(),
        message: message.trim(),
        priority,
        assign_me: assignMe,
      };
      // Sem sinal, o chamado fica guardado no celular com as fotos e abre sozinho quando o sinal voltar (ADR 0791).
      const done = await outbox.submit<OpenedTicket>({
        kind: 'open',
        label: `Chamado de ${input.requester_name} · ${condominium!.name}`,
        payload: { input },
        files: photos,
      });
      reset();
      if (done.kind === 'saved') {
        await dialog.notice({
          title: 'Chamado guardado no celular',
          message: 'Sem internet agora. O chamado e as fotos vão sozinhos para o ERP quando o sinal voltar, e o protocolo aparece na Fila.',
          tone: 'info',
        });
        return;
      }
      dialog.toast(`Chamado ${done.result.protocol} aberto`);
      router.push(`/chamados/${done.result.id}`);
    } catch (e) {
      await dialog.notice({ title: 'Não deu para abrir', message: e instanceof ApiError ? e.message : 'Tente de novo em instantes.', tone: 'error' });
    } finally {
      setBusy(false);
    }
  }

  if (options.loading) {
    return (
      <Screen title="Novo chamado" tab>
        <Loading />
      </Screen>
    );
  }
  if (options.error) {
    return (
      <Screen title="Novo chamado" tab>
        <ErrorBox error={options.error} onRetry={options.reload} />
      </Screen>
    );
  }
  if (me && !me.can_attend_sac) {
    return (
      <Screen title="Novo chamado" tab>
        <Card>
          <Text style={styles.note}>Abrir chamado pelo app é com a equipe de atendimento. Peça a permissão de atendimento ao administrador.</Text>
        </Card>
      </Screen>
    );
  }

  const unitItems = (units.data ?? []).map((u) => ({ id: u.id, label: u.label }));
  const quick = unitItems.slice(0, QUICK_UNITS);
  const unitShown = unit && !quick.some((u) => u.id === unit.id) ? [unit, ...quick.slice(0, QUICK_UNITS - 1)] : quick;

  return (
    <View style={{ flex: 1 }}>
      <Screen title="Novo chamado" tab>
        <OfflineBanner staleAt={copy.staleAt} waiting={outbox.waiting} noun={['envio guardado', 'envios guardados']} />

        <Block icon="location" title="Onde">
          <Picker
            label="Condomínio"
            placeholder="Escolha o condomínio"
            icon="business-outline"
            items={(options.data?.condominiums ?? []).map((c) => ({ id: c.id, label: c.name }))}
            value={condominium ? { id: condominium.id, label: condominium.name } : null}
            onChange={(item) => {
              setCondominium(item ? { id: item.id, name: item.label } : null);
              setUnit(null);
              setMoreUnits(false);
            }}
          />
          {condominium ? (
            units.loading ? (
              <Text style={styles.hint}>Carregando unidades…</Text>
            ) : (
              <>
                <View style={styles.units} accessibilityLabel="Unidade">
                  <UnitChip label="Área comum" on={unit === null} onPress={() => setUnit(null)} />
                  {unitShown.map((u) => (
                    <UnitChip key={u.id} label={shortUnit(u.label)} a11y={u.label} on={unit?.id === u.id} onPress={() => setUnit(u)} />
                  ))}
                  {unitItems.length > QUICK_UNITS ? (
                    <Pressable onPress={() => setMoreUnits((m) => !m)} accessibilityRole="button" style={styles.more} hitSlop={6}>
                      <Text style={styles.moreText}>{moreUnits ? 'menos' : `todas (${unitItems.length})`} ›</Text>
                    </Pressable>
                  ) : null}
                </View>
                {moreUnits ? (
                  <Picker label="Unidade" placeholder="Buscar a unidade" items={unitItems} value={unit} onChange={(u) => { setUnit(u); setMoreUnits(false); }} clearLabel="Área comum (sem unidade)" startOpen />
                ) : null}
              </>
            )
          ) : null}
        </Block>

        <Block icon="person" title="Quem pediu">
          <View style={styles.channels} accessibilityRole="radiogroup" accessibilityLabel="Como chegou">
            {NEW_CHANNELS.map((c) => {
              const on = c === channel;
              return (
                <Pressable key={c} onPress={() => setChannel(c as Channel)} accessibilityRole="radio" accessibilityState={{ selected: on }} style={[styles.channel, on && styles.channelOn]}>
                  <Ionicons name={CHANNEL_ICONS[c as Channel]} size={15} color={on ? colors.accent : colors.faint} />
                  <Text style={[styles.channelText, on && styles.channelTextOn]}>{CHANNEL_LABELS[c]}</Text>
                </Pressable>
              );
            })}
          </View>
          <Input value={name} onChangeText={setName} placeholder="Nome de quem pediu" autoCapitalize="words" accessibilityLabel="Quem pediu" />
          <View style={styles.pair}>
            <Input style={{ flex: 1.4 }} icon="call-outline" value={phone} onChangeText={(t) => setPhone(applyMask('phone', t))} placeholder="(31) 00000-0000" keyboardType="phone-pad" maxLength={15} accessibilityLabel="Telefone" />
            <Input style={{ flex: 1 }} icon="mail-outline" value={email} onChangeText={setEmail} placeholder="E-mail" keyboardType="email-address" autoCapitalize="none" autoCorrect={false} accessibilityLabel="E-mail (opcional)" />
          </View>
          <Text style={styles.hint}>Telefone ou e-mail: um dos dois.</Text>
        </Block>

        <Block icon="chatbubble-ellipses" title="O pedido">
          <Input value={subject} onChangeText={setSubject} placeholder="Assunto (ex.: vazamento na garagem)" maxLength={180} accessibilityLabel="Assunto" />
          <Input value={message} onChangeText={setMessage} multiline placeholder="O que a pessoa contou" accessibilityLabel="Descrição" />
          <View style={styles.photoRow}>
            {photos.map((p, i) => (
              <Pressable key={p.uri} onPress={() => setPhotos((cur) => cur.filter((_, j) => j !== i))} accessibilityRole="button" accessibilityLabel={`Tirar a foto ${i + 1}`}>
                <Image source={{ uri: p.uri }} style={styles.thumb} />
                <View style={styles.thumbX}>
                  <Ionicons name="close" size={12} color={colors.onBrand} />
                </View>
              </Pressable>
            ))}
            {photos.length < MAX_PHOTOS ? (
              <>
                <Pressable onPress={() => void addPhotos('camera')} style={styles.add} accessibilityRole="button" accessibilityLabel="Tirar foto">
                  <Ionicons name="camera-outline" size={21} color={colors.accent} />
                </Pressable>
                <Pressable onPress={() => void addPhotos('library')} style={styles.add} accessibilityRole="button" accessibilityLabel="Escolher fotos">
                  <Ionicons name="images-outline" size={21} color={colors.accent} />
                </Pressable>
                <Text style={styles.hint}>até {MAX_PHOTOS} fotos</Text>
              </>
            ) : null}
          </View>
        </Block>

        <View style={styles.priorities} accessibilityRole="radiogroup" accessibilityLabel="Prioridade">
          {PRIORITIES.map((p) => {
            const on = p === priority;
            return (
              <Pressable key={p} onPress={() => setPriority(p)} accessibilityRole="radio" accessibilityState={{ selected: on }} accessibilityLabel={`Prioridade ${PRIORITY_LABELS[p]}`} style={[styles.priority, on && { borderColor: PRIORITY_COLORS[p], borderWidth: 1.5 }]}>
                <View style={[styles.prioDot, { backgroundColor: PRIORITY_COLORS[p] }]} />
                <Text style={[styles.prioText, on && styles.prioTextOn]}>{PRIORITY_LABELS[p]}</Text>
              </Pressable>
            );
          })}
        </View>
        <View style={styles.proto}>
          <Ionicons name="pricetag-outline" size={14} color={colors.brandStrong} />
          <Text style={styles.protoText}>O protocolo SAC sai ao salvar e vai no aviso para quem pediu, quando tiver e-mail.</Text>
        </View>
        {/* Espaço para a barra de Abrir chamado, que fica presa acima das abas. */}
        <View style={{ height: 72 }} />
      </Screen>

      {keyboard ? null : (
        <View pointerEvents="box-none" style={[styles.footerWrap, { paddingBottom: Math.max(insets.bottom, space[3]) + TAB_BAR_HEIGHT + 10 }]}>
          <View style={styles.footer}>
            <Text style={styles.assignText}>Fica comigo</Text>
            <Switch value={assignMe} onValueChange={setAssignMe} trackColor={{ true: colors.accent, false: colors.border }} thumbColor={colors.surface} accessibilityLabel="Fica comigo" />
            <View style={{ flex: 1 }} />
            <Pressable onPress={() => void save()} disabled={busy} accessibilityRole="button" accessibilityState={{ busy }} style={({ pressed }) => [styles.open, (pressed || busy) && { opacity: 0.75 }]}>
              {busy ? <ActivityIndicator color={colors.onBrand} /> : <Ionicons name="checkmark" size={18} color={colors.onBrand} />}
              <Text style={styles.openText}>Abrir chamado</Text>
            </Pressable>
          </View>
        </View>
      )}
    </View>
  );
}

/** Ícone de cada canal do Novo chamado (ADR 0792). */
const CHANNEL_ICONS: Record<Channel, React.ComponentProps<typeof Ionicons>['name']> = { telefone: 'call', whatsapp: 'logo-whatsapp', presencial: 'walk' };
/** Unidades mostradas em botões antes do "todas". */
const QUICK_UNITS = 11;

/** "Apto 102" vira "102" no botão; o nome inteiro fica para o leitor de tela. */
function shortUnit(label: string): string {
  return label.replace(/^(apto\.?|apartamento|ap\.?)\s*/i, '');
}

function Block({ icon, title, children }: { icon: React.ComponentProps<typeof Ionicons>['name']; title: string; children: ReactNode }) {
  return (
    <View style={styles.block}>
      <View style={styles.blockHead}>
        <Ionicons name={icon} size={13} color={colors.accent} />
        <Text style={styles.blockTitle}>{title}</Text>
      </View>
      {children}
    </View>
  );
}

function UnitChip({ label, a11y, on, onPress }: { label: string; a11y?: string; on: boolean; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} accessibilityRole="radio" accessibilityState={{ selected: on }} accessibilityLabel={a11y ?? label} style={[styles.unit, on && styles.unitOn]}>
      <Text style={[styles.unitText, on && styles.unitTextOn]}>{label}</Text>
    </Pressable>
  );
}

function Input({ icon, style, multiline, ...props }: TextInputProps & { icon?: React.ComponentProps<typeof Ionicons>['name']; style?: object }) {
  return (
    <View style={[styles.input, multiline && styles.inputMulti, style]}>
      {icon ? <Ionicons name={icon} size={15} color={colors.faint} /> : null}
      <TextInput placeholderTextColor={colors.faint} multiline={multiline} style={[styles.inputText, multiline && { minHeight: 64, textAlignVertical: 'top' }]} {...props} />
    </View>
  );
}

type Item = { id: number; label: string };

/** Lista com busca, para escolher condomínio e unidade sem abrir uma janela comprida. */
function Picker({ label, placeholder, items, value, onChange, clearLabel, icon, startOpen = false }: { label: string; placeholder: string; items: Item[]; value: Item | null; onChange: (item: Item | null) => void; clearLabel?: string; icon?: React.ComponentProps<typeof Ionicons>['name']; startOpen?: boolean }) {
  const [open, setOpen] = useState(startOpen);
  const [filter, setFilter] = useState('');
  const shown = useMemo(() => {
    const f = filter.trim().toLowerCase();
    return (f ? items.filter((i) => i.label.toLowerCase().includes(f)) : items).slice(0, 8);
  }, [items, filter]);

  return (
    <View style={styles.field}>
      <Pressable onPress={() => setOpen((o) => !o)} accessibilityRole="button" accessibilityLabel={`${label}: ${value?.label ?? placeholder}`} style={styles.select}>
        {icon ? <Ionicons name={icon} size={17} color={colors.accent} /> : null}
        <Text style={[styles.selectText, !value && { color: colors.faint }, !!value && { fontFamily: fonts.medium }]} numberOfLines={1}>
          {value?.label ?? placeholder}
        </Text>
        <Ionicons name={open ? 'chevron-up' : 'chevron-down'} size={18} color={colors.accent} />
      </Pressable>
      {open ? (
        <View style={styles.list}>
          {items.length > 8 ? (
            <TextInput value={filter} onChangeText={setFilter} placeholder="Buscar" placeholderTextColor={colors.faint} style={styles.filter} accessibilityLabel={`Buscar ${label.toLowerCase()}`} />
          ) : null}
          {clearLabel ? (
            <Pressable onPress={() => { onChange(null); setOpen(false); }} style={styles.option} accessibilityRole="button">
              <Text style={[styles.optionText, { color: colors.muted }]}>{clearLabel}</Text>
            </Pressable>
          ) : null}
          {shown.map((i) => (
            <Pressable key={i.id} onPress={() => { onChange(i); setOpen(false); setFilter(''); }} style={styles.option} accessibilityRole="button" accessibilityState={{ selected: value?.id === i.id }}>
              <Text style={[styles.optionText, value?.id === i.id && { color: colors.accent, fontFamily: fonts.semibold }]}>{i.label}</Text>
            </Pressable>
          ))}
          {shown.length === 0 ? <Text style={styles.empty}>Nada encontrado.</Text> : null}
        </View>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  note: { fontFamily: fonts.regular, fontSize: 15, color: colors.muted },
  field: { gap: 6 },
  block: { backgroundColor: colors.surface, borderRadius: radius.lg, borderWidth: 1, borderColor: colors.border, padding: space[3] + 2, gap: space[2] },
  blockHead: { flexDirection: 'row', alignItems: 'center', gap: 6, marginBottom: 2 },
  blockTitle: { fontFamily: fonts.bold, fontSize: 12, letterSpacing: 0.8, textTransform: 'uppercase', color: colors.muted },
  hint: { fontFamily: fonts.regular, fontSize: 12, color: colors.muted },
  select: { flexDirection: 'row', alignItems: 'center', gap: space[2], height: 46, borderRadius: radius.md, borderWidth: 1, borderColor: '#dfe2df', backgroundColor: colors.surface, paddingHorizontal: space[3] },
  selectText: { flex: 1, fontFamily: fonts.regular, fontSize: 15, color: colors.text },
  list: { backgroundColor: colors.surface, borderRadius: radius.md, borderWidth: 1, borderColor: colors.border, overflow: 'hidden' },
  filter: { height: 42, paddingHorizontal: space[3], fontFamily: fonts.regular, fontSize: 15, color: colors.text, borderBottomWidth: 1, borderBottomColor: colors.border },
  option: { paddingHorizontal: space[3], paddingVertical: 11, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: colors.border },
  optionText: { fontFamily: fonts.regular, fontSize: 15, color: colors.text },
  empty: { fontFamily: fonts.regular, fontSize: 14, color: colors.faint, padding: space[3] },
  units: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, alignItems: 'center' },
  unit: { paddingHorizontal: 11, paddingVertical: 7, borderRadius: 10, backgroundColor: colors.surfaceMuted },
  unitOn: { backgroundColor: colors.sidebar },
  unitText: { fontFamily: fonts.semibold, fontSize: 13, color: colors.info },
  unitTextOn: { color: colors.onDark },
  more: { paddingHorizontal: 6, paddingVertical: 7 },
  moreText: { fontFamily: fonts.semibold, fontSize: 13, color: colors.brand },
  channels: { flexDirection: 'row', gap: 6 },
  channel: { flex: 1, height: 40, borderRadius: 11, borderWidth: 1, borderColor: colors.border, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 5 },
  channelOn: { backgroundColor: colors.accentSoft, borderColor: colors.accent, borderWidth: 1.5 },
  channelText: { fontFamily: fonts.semibold, fontSize: 13, color: colors.muted },
  channelTextOn: { color: colors.warning },
  pair: { flexDirection: 'row', gap: space[2] },
  input: { flexDirection: 'row', alignItems: 'center', gap: 8, minHeight: 46, borderRadius: radius.md, borderWidth: 1, borderColor: '#dfe2df', backgroundColor: colors.surface, paddingHorizontal: space[3] },
  inputMulti: { alignItems: 'flex-start', paddingVertical: 10 },
  inputText: { flex: 1, fontFamily: fonts.regular, fontSize: 15, color: colors.text, paddingVertical: 0 },
  photoRow: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: space[2] },
  thumb: { width: 46, height: 46, borderRadius: radius.md, backgroundColor: colors.surfaceMuted },
  thumbX: { position: 'absolute', top: -5, right: -5, width: 20, height: 20, borderRadius: 10, backgroundColor: colors.sidebar, alignItems: 'center', justifyContent: 'center' },
  add: { width: 46, height: 46, borderRadius: radius.md, borderWidth: 1.5, borderStyle: 'dashed', borderColor: colors.accent, backgroundColor: '#fcf8ec', alignItems: 'center', justifyContent: 'center' },
  priorities: { flexDirection: 'row', gap: 6 },
  priority: { flex: 1, height: 38, borderRadius: 10, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.surface, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 5 },
  prioDot: { width: 8, height: 8, borderRadius: 4 },
  prioText: { fontFamily: fonts.semibold, fontSize: 12.5, color: colors.muted },
  prioTextOn: { color: colors.text },
  proto: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 2 },
  protoText: { flex: 1, fontFamily: fonts.regular, fontSize: 12, color: colors.brandStrong },
  // Fundo da cor da tela atrás da barra, para o formulário não aparecer entre ela e as abas.
  footerWrap: { position: 'absolute', left: 0, right: 0, bottom: 0, paddingTop: space[2], paddingHorizontal: space[4], backgroundColor: colors.canvas },
  footer: { flexDirection: 'row', alignItems: 'center', gap: space[2], backgroundColor: colors.surface, borderRadius: radius.lg, borderWidth: 1, borderColor: colors.border, paddingVertical: 8, paddingLeft: 14, paddingRight: 8, shadowColor: colors.sidebar, shadowOpacity: 0.12, shadowRadius: 14, shadowOffset: { width: 0, height: 6 }, elevation: 4 },
  assignText: { fontFamily: fonts.semibold, fontSize: 14, color: colors.text },
  open: { height: 44, flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 18, borderRadius: radius.md, backgroundColor: colors.brand },
  openText: { fontFamily: fonts.semibold, fontSize: 15, color: colors.onBrand },
});
