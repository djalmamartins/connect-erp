import Ionicons from '@expo/vector-icons/Ionicons';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { dialog } from '../../src/ui/Dialog';
import type { View as QueueView } from '../../src/api/sac';
import { useAuth } from '../../src/auth/AuthContext';
import { storage } from '../../src/auth/storage';
import { apiBaseUrl } from '../../src/config';
import { meuDiaWebUrl, openMeuDia } from '../../src/lib/apps';
import { longToday } from '../../src/lib/format';
import { setBadge } from '../../src/lib/push';
import { badgeCount, queueCondominium, sortQueue, VIEWS } from '../../src/lib/tickets';
import { useOutbox } from '../../src/lib/OutboxContext';
import { useCopy } from '../../src/lib/sacOffline';
import { usePagedTickets } from '../../src/lib/usePagedTickets';
import { useResource } from '../../src/lib/useResource';
import { colors, fonts, radius, space } from '../../src/theme';
import { Empty, ErrorBox, Loading, Screen } from '../../src/ui/kit';
import { PersonAvatar } from '../../src/ui/PersonAvatar';
import { OfflineBanner } from '../../src/ui/OfflineBanner';
import { LoadMore } from '../../src/ui/LoadMore';
import { TicketRow } from '../../src/ui/TicketRow';

/**
 * Fila do SAC (visual da ADR 0792): "Olá" com o selo Online no site, quatro números grandes (Meus, Sem resp.,
 * Atrasados, Todos) que são o próprio filtro, condomínio num botão só (ADR 0670) e o atalho do Meu Dia.
 * Atrasado fica em vermelho e vai para o topo. A chave do balão do site fica no Perfil; a busca, na aba Buscar.
 */
export default function Fila() {
  const { api, me } = useAuth();
  const [view, setView] = useState<QueueView>('mine');
  const outbox = useOutbox();
  // Sem internet, a Fila e os números vêm da cópia guardada no celular (ADR 0791).
  const copy = useCopy();
  const options = useResource(() => copy.withCopy('options', () => api.options()), []);
  const condominiums = options.data?.condominiums ?? [];
  // null = ainda lendo o filtro guardado; 0 = todos os condomínios.
  const [condominium, setCondominium] = useState<number | null>(null);
  useEffect(() => {
    if (!options.data) return;
    void storage.getQueueCondominium().then((saved) => setCondominium(queueCondominium(saved, options.data?.condominiums ?? [])));
  }, [options.data]);
  const ready = condominium !== null;
  const summary = useResource(() => (ready ? copy.withCopy(`summary:${condominium}`, () => api.summary(condominium)) : Promise.resolve(null)), [condominium]);
  const day = useResource(() => api.myDay(), []);
  const list = usePagedTickets(
    (before) => (ready ? (before === 0 ? copy.withCopy(`fila:${view}:${condominium}`, () => api.tickets(view, '', condominium, before)) : api.tickets(view, '', condominium, before)) : null),
    [view, condominium],
  );
  // Chamado novo guardado sem internet: quando chega ao ERP, a Fila atualiza.
  const openSaved = outbox.state.items.filter((i) => i.kind === 'open');
  const savedBefore = useRef(openSaved.length);
  useEffect(() => {
    if (openSaved.length < savedBefore.current) {
      void list.reload();
      void summary.reload();
    }
    savedBefore.current = openSaved.length;
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [openSaved.length]);

  async function savedAction(id: string, refused: boolean) {
    const i = await dialog.choose({
      title: refused ? 'O ERP não aceitou este chamado' : 'Chamado guardado no celular',
      options: [{ label: refused ? 'Tentar de novo' : 'Enviar agora', icon: 'cloud-upload' }, { label: 'Apagar do celular', icon: 'trash', danger: true }],
    });
    if (i === 0) {
      if (refused) outbox.retry(id);
      else void outbox.sendAll();
    }
    if (i === 1 && (await dialog.confirm({ title: 'Apagar este chamado?', message: 'Ele ainda não chegou ao ERP. As fotos também são apagadas.', confirm: 'Apagar' }))) {
      outbox.discard(id);
    }
  }

  function chooseCondominium(id: number) {
    setCondominium(id);
    void storage.setQueueCondominium(id);
  }
  // Selo "Online no site" só para quem atende (a API devolve 403 para quem só acompanha); a chave fica no Perfil.
  const presence = useResource(() => (me?.can_attend_sac ? api.presence() : Promise.resolve(null)), [me?.can_attend_sac]);

  async function pickCondominium() {
    const all = [{ id: 0, name: 'Todos os condomínios' }, ...condominiums];
    const i = await dialog.choose({ title: 'Condomínio da fila', options: all.map((c) => ({ label: c.name, icon: c.id === (condominium ?? 0) ? 'checkmark-circle' : 'business-outline' })) });
    if (i !== null) chooseCondominium(all[i].id);
  }

  // O número no ícone é sempre da fila inteira: com um condomínio escolhido, fica o último valor geral.
  useEffect(() => {
    if (condominium === 0) void setBadge(badgeCount(summary.data));
  }, [summary.data, condominium]);

  // Volta de um chamado ou do Perfil: atualiza a fila, os números e o selo do site.
  useFocusEffect(
    useCallback(() => {
      void summary.reload();
      void list.reload();
      void presence.reload();
      // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []),
  );

  const reload = async () => {
    await Promise.all([summary.reload(), list.reload(), day.reload(), presence.reload()]);
  };
  const s = summary.data;
  const counts: Partial<Record<QueueView, number>> = s ? { mine: s.mine_open, unassigned: s.unassigned, overdue: s.overdue, all: s.open_total } : {};
  const tickets = list.tickets ? sortQueue(list.tickets) : [];
  const p = presence.data;
  const condoName = condominium ? condominiums.find((c) => c.id === condominium)?.name ?? 'Condomínio' : 'Todos os condomínios';
  const dayCount = day.data ? day.data.summary.commitments + day.data.summary.to_schedule : 0;

  const onlinePill = p ? (
    <Pressable onPress={() => router.navigate('/perfil')} accessibilityRole="button" accessibilityLabel={p.shown ? 'Online no site. Mudar no Perfil' : 'Fora do balão do site. Mudar no Perfil'} style={[styles.pill, p.shown && styles.pillOn]}>
      <View>
        <PersonAvatar name={me?.name} photo={me?.photo} size={30} />
        <View style={[styles.pillDot, !p.shown && styles.pillDotOff]} />
      </View>
      <Text style={styles.pillText}>
        <Text style={styles.pillStrong}>{p.shown ? 'Online' : 'Fora'}</Text>
        {'\n'}no site
      </Text>
    </Pressable>
  ) : null;

  return (
    <Screen title={me ? `Olá, ${me.first_name || me.name}` : 'Atendimento'} eyebrow={longToday()} right={onlinePill} tab refreshing={list.refreshing} onRefresh={reload}>
      <OfflineBanner staleAt={copy.staleAt} waiting={outbox.waiting} noun={['envio guardado', 'envios guardados']} />
      {openSaved.map((item) => (
        <Pressable key={item.id} onPress={() => void savedAction(item.id, item.error !== null)} accessibilityRole="button" style={[styles.saved, item.error ? styles.savedError : null]}>
          <Ionicons name={item.error ? 'alert-circle' : 'cloud-upload-outline'} size={20} color={item.error ? colors.danger : colors.warning} />
          <View style={{ flex: 1 }}>
            <Text style={styles.savedTitle}>{item.label}</Text>
            <Text style={[styles.savedSub, item.error ? { color: colors.danger } : null]}>
              {item.error ? `Não aberto: ${item.error}` : 'Guardado no celular. Abre sozinho quando o sinal voltar.'}
            </Text>
          </View>
        </Pressable>
      ))}

      <View style={styles.tiles} accessibilityRole="tablist">
        {VIEWS.map((v) => {
          const on = v.key === view;
          const n = counts[v.key];
          const late = v.key === 'overdue';
          const lateMine = late && s && s.mine_overdue > 0 ? `${s.mine_overdue} seu${s.mine_overdue > 1 ? 's' : ''}` : null;
          return (
            <Pressable
              key={v.key}
              onPress={() => setView(v.key)}
              accessibilityRole="tab"
              accessibilityLabel={`${v.label}, ${n ?? 0}${lateMine ? `, ${lateMine}` : ''}`}
              accessibilityState={{ selected: on }}
              style={({ pressed }) => [styles.tile, late && (n ?? 0) > 0 && styles.tileLate, on && styles.tileOn, pressed && { opacity: 0.8 }]}
            >
              <Text style={[styles.tileNumber, late && (n ?? 0) > 0 && { color: colors.danger }, on && styles.tileNumberOn]}>{n ?? '–'}</Text>
              <Text style={[styles.tileLabel, on && styles.tileLabelOn]} numberOfLines={1} adjustsFontSizeToFit>
                {v.short}
              </Text>
            </Pressable>
          );
        })}
      </View>

      {condominiums.length > 1 || day.data ? (
        <View style={styles.tools}>
          {condominiums.length > 1 ? (
            <Pressable onPress={() => void pickCondominium()} accessibilityRole="button" accessibilityLabel={`Condomínio da fila: ${condoName}`} style={styles.condo}>
              <Ionicons name="business-outline" size={16} color={colors.accent} />
              <Text style={styles.condoText} numberOfLines={1}>{condoName}</Text>
              <Ionicons name="chevron-down" size={15} color={colors.accent} />
            </Pressable>
          ) : <View style={{ flex: 1 }} />}
          {day.data ? (
            <Pressable onPress={() => void openMeuDia(meuDiaWebUrl(apiBaseUrl()))} accessibilityRole="button" accessibilityLabel={`Abrir o Meu Dia: ${day.data.summary.commitments} compromissos, ${day.data.summary.to_schedule} para agendar`} style={styles.day}>
              <Ionicons name="calendar" size={15} color={colors.accent} />
              <Text style={styles.dayText}>Meu Dia{dayCount > 0 ? ` · ${dayCount}` : ''}</Text>
              {day.data.summary.overdue > 0 ? <View style={styles.dayLate} /> : null}
            </Pressable>
          ) : null}
        </View>
      ) : null}

      {list.loading || !ready ? (
        <Loading />
      ) : list.error ? (
        <ErrorBox error={list.error} onRetry={list.reload} />
      ) : tickets.length === 0 ? (
        <Empty text={view === 'mine' ? 'Nenhum chamado seu em aberto. Veja os sem responsável.' : condominium ? 'Nada por aqui neste condomínio.' : 'Nada por aqui.'} />
      ) : (
        <>
          {tickets.map((t) => (
            <TicketRow key={t.id} ticket={t} />
          ))}
          <LoadMore hasMore={list.hasMore} busy={list.loadingMore} error={list.moreError} onPress={() => void list.loadMore()} />
        </>
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  saved: { flexDirection: 'row', alignItems: 'center', gap: space[3], borderRadius: radius.lg, borderWidth: 1, borderStyle: 'dashed', borderColor: colors.warning, backgroundColor: colors.warningSoft, padding: space[3] },
  savedError: { borderColor: colors.danger, backgroundColor: colors.dangerSoft },
  savedTitle: { fontFamily: fonts.semibold, fontSize: 14, color: colors.text },
  savedSub: { fontFamily: fonts.regular, fontSize: 12, color: colors.warning },
  pill: { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, borderRadius: radius.pill, paddingVertical: 4, paddingLeft: 4, paddingRight: 10, alignSelf: 'center' },
  pillOn: { borderColor: '#cfe8d8' },
  pillDot: { position: 'absolute', right: -1, bottom: -1, width: 11, height: 11, borderRadius: 6, backgroundColor: '#16a34a', borderWidth: 2, borderColor: colors.surface },
  pillDotOff: { backgroundColor: colors.faint },
  pillText: { fontFamily: fonts.regular, fontSize: 11, lineHeight: 13, color: colors.muted },
  pillStrong: { fontFamily: fonts.semibold, color: colors.text },
  tiles: { flexDirection: 'row', gap: space[2] },
  tile: { flex: 1, alignItems: 'center', paddingTop: 10, paddingBottom: 9, borderRadius: 14, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border },
  tileLate: { borderColor: '#f3c3c7' },
  tileOn: { backgroundColor: colors.sidebar, borderColor: colors.sidebar },
  tileNumber: { fontFamily: fonts.bold, fontSize: 24, letterSpacing: -0.5, color: colors.text, fontVariant: ['tabular-nums'] },
  tileNumberOn: { color: colors.onDark },
  tileLabel: { fontFamily: fonts.semibold, fontSize: 11.5, color: colors.muted, paddingHorizontal: 4 },
  tileLabelOn: { color: colors.surface },
  tools: { flexDirection: 'row', gap: space[2] },
  condo: { flex: 1, height: 38, flexDirection: 'row', alignItems: 'center', gap: 7, paddingHorizontal: 11, borderRadius: 11, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border },
  condoText: { flex: 1, fontFamily: fonts.semibold, fontSize: 13.5, color: colors.text },
  day: { height: 38, flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 11, borderRadius: 11, backgroundColor: colors.accentSoft, borderWidth: 1, borderColor: colors.accentLine },
  dayText: { fontFamily: fonts.semibold, fontSize: 13, color: colors.warning },
  dayLate: { width: 7, height: 7, borderRadius: 4, backgroundColor: colors.danger },
});
