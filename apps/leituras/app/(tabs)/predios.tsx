import Ionicons from '@expo/vector-icons/Ionicons';
import { router, type Href } from 'expo-router';
import { useMemo, useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import type { Kind, Meter } from '../../src/api/leituras';
import { useWork } from '../../src/lib/WorkContext';
import { formatReading, groupByUnit, issueTag, KIND_LABEL, matchUnit, meterKey, shortUnit, unitDone, type MeterState, type UnitGroup } from '../../src/lib/reading';
import { colors, fonts, kindTone, radius, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Body, Button, Card, Empty, ErrorBox, Loading, Screen } from '../../src/ui/kit';
import { OfflineBanner } from '../../src/ui/OfflineBanner';
import { UnitSheet } from '../../src/ui/UnitSheet';
import { count } from '../../src/lib/format';

type Scope = Kind | 'all';
type Order = 'up' | 'down';
type Section = 'todo' | 'done';

/** Cor do quadrado de um relógio só (Água ou Gás escolhido). */
function tileTone(state: MeterState, look: boolean): { bg: string; border: string; fg: string; dashed?: boolean } {
  if (state === 'skipped') return { bg: colors.surface, border: colors.danger, fg: colors.danger, dashed: true };
  if (state === 'failed') return { bg: colors.dangerSoft, border: '#f1c4be', fg: colors.danger };
  if (look) return { bg: colors.warningSoft, border: '#f1d9a6', fg: colors.warning };
  if (state === 'pending') return { bg: colors.infoSoft, border: '#bfdaf2', fg: colors.info };
  if (state === 'done') return { bg: colors.successSoft, border: colors.accentLine, fg: colors.success };
  return { bg: colors.surface, border: colors.border, fg: colors.faint };
}

/**
 * Prédio (ADR 0695, 0788): as unidades em quadrados, separadas em "Sem leitura" e "Com leitura". No alto, Água, Gás ou
 * Os dois; a ordem do térreo para cima ou do alto para baixo; a busca pela unidade ou bloco; e quanto já foi lido. Num
 * tipo só, o quadrado abre o relógio; em Os dois, mostra água e gás e, ao tocar, pergunta qual ler (duplex, gás em
 * outro andar). A pessoa escolhe a ordem: não há sequência.
 */
export default function Predio() {
  const work = useWork();
  const { route, building, competence } = work;
  const kinds = useMemo(() => (route ? (Object.keys(route.kinds) as Kind[]) : []), [route]);
  const [scope, setScope] = useState<Scope | null>(null);
  const [order, setOrder] = useState<Order>('up');
  const [q, setQ] = useState('');
  const [closed, setClosed] = useState<Record<Section, boolean>>({ todo: false, done: true });
  const [sending, setSending] = useState(false);
  const [sheet, setSheet] = useState<UnitGroup | null>(null);

  const current: Scope = scope && (scope === 'all' ? kinds.length > 1 : kinds.includes(scope)) ? scope : (kinds[0] ?? 'all');
  const state = work.meterState;
  const item = (m: Meter) => work.queue.items.find((i) => i.key === meterKey(m.meter_id, competence));
  const look = (m: Meter) => m.issues.length > 0 || item(m)?.flagged === true;
  const meters = useMemo(() => (route?.meters ?? []).filter((m) => current === 'all' || m.kind === current), [route, current]);
  const groups = groupByUnit(meters, order).filter((g) => matchUnit(g, q));
  const todo = groups.filter((g) => !unitDone(g, state));
  const done = groups.filter((g) => unitDone(g, state));
  const read = meters.filter((m) => state(m) === 'done' || state(m) === 'pending').length;
  const percent = meters.length > 0 ? Math.round((read / meters.length) * 100) : 0;
  const pending = work.pendingFor(building?.id ?? null);
  const both = kinds.length === 3 ? 'Todos' : 'Os dois';

  async function send() {
    setSending(true);
    try {
      const summary = await work.sendAll(building?.id ?? null);
      router.push({ pathname: '/enviado', params: { ...summary } } as unknown as Href);
    } finally {
      setSending(false);
    }
  }

  async function openMeter(m: Meter) {
    if (state(m) === 'skipped') {
      const skipInfo = work.queue.skips.find((s) => s.key === meterKey(m.meter_id, competence));
      const choice = await dialog.choose({
        title: `${m.unit_label || 'Relógio'} · ${KIND_LABEL[m.kind]} foi pulado`,
        message: skipInfo?.reason ?? undefined,
        options: [{ label: 'Fazer a leitura agora', icon: 'camera' }, { label: 'Voltar para "falta"', icon: 'arrow-undo' }],
      });
      if (choice === 1) work.unskip(m);
      if (choice !== 0) return;
    }
    if (m.reading?.billed) {
      await dialog.notice({ title: 'Leitura já cobrada', message: 'Esta leitura já virou cobrança no ERP e não muda mais.' });
      return;
    }
    router.push(`/leitura/${m.meter_id}` as Href);
  }

  /** Em Os dois: abre a folha de baixo com um cartão para cada relógio da unidade (ADR 0793). */
  function openUnit(g: UnitGroup) {
    if (g.meters.length === 1) return void openMeter(g.meters[0]);
    setSheet(g);
  }

  /** Pula os relógios ainda sem leitura da unidade (sem acesso). */
  function skipUnit(g: UnitGroup) {
    for (const m of g.meters.filter((x) => state(x) === 'todo')) work.skip(m, 'Sem acesso ao relógio');
  }

  /** Quanto foi lido em cada recorte, para o seletor Água / Gás / Os dois. */
  const scopeCount = (k: Scope): string => {
    const list = (route?.meters ?? []).filter((m) => k === 'all' || m.kind === k);
    return `${list.filter((m) => state(m) === 'done' || state(m) === 'pending').length}/${list.length}`;
  };

  const statusText = (m: Meter): string => {
    const local = item(m);
    if (local) return local.error ? 'não foi' : 'a enviar';
    if (m.reading) return look(m) && m.issues[0] ? issueTag(m.issues[0], m.reading.consumption, m.average) : formatReading(m.reading.reading);
    return state(m) === 'skipped' ? 'pulado' : 'falta';
  };

  const tile = (g: UnitGroup) => {
    const name = shortUnit(g.label);
    const single = current !== 'all' || g.meters.length === 1;
    const m = g.meters[0];
    const allRead = unitDone(g, state);
    const tone = single
      ? tileTone(state(m), look(m))
      : tileTone(allRead ? (g.meters.some((x) => state(x) === 'pending') ? 'pending' : 'done') : 'todo', allRead && g.meters.some(look));
    return (
      <Pressable
        key={g.key}
        onPress={() => void (single ? openMeter(m) : openUnit(g))}
        accessibilityRole="button"
        accessibilityLabel={`${g.label}: ${g.meters.map((x) => `${KIND_LABEL[x.kind]} ${statusText(x)}`).join(', ')}`}
        style={({ pressed }) => [styles.tile, { backgroundColor: tone.bg, borderColor: tone.border, borderStyle: tone.dashed ? 'dashed' : 'solid' }, pressed && { opacity: 0.6 }]}
      >
        {name.sub ? <Text style={styles.tileSub} numberOfLines={1}>{name.sub}</Text> : null}
        <Text style={styles.tileMain} numberOfLines={1} adjustsFontSizeToFit>
          {name.main}
        </Text>
        {single ? (
          state(m) !== 'todo' ? <Text style={[styles.tileState, { color: tone.fg }]} numberOfLines={1}>{statusText(m)}</Text> : null
        ) : allRead ? (
          <Text style={[styles.tileState, { color: tone.fg }]} numberOfLines={1}>
            {g.meters.some(look) ? `! ${statusText(g.meters.find(look) ?? m)}` : g.meters.some((x) => state(x) === 'pending') ? 'a enviar' : `✓ ${g.meters.map((x) => KIND_LABEL[x.kind].toLowerCase()).join(' e ')}`}
          </Text>
        ) : (
          <View style={styles.halves}>
            {g.meters.map((x) => {
              const t = kindTone[x.kind];
              const st = state(x);
              const ok = st === 'done' || st === 'pending';
              return (
                <View key={x.meter_id} style={[styles.half, { backgroundColor: ok ? t.fg : st === 'skipped' ? colors.dangerSoft : t.bg }]}>
                  <Ionicons name={st === 'pending' ? 'cloud-upload' : ok ? 'checkmark' : st === 'skipped' ? 'remove' : t.icon} size={13} color={ok ? '#fff' : st === 'skipped' ? colors.danger : t.fg} />
                </View>
              );
            })}
          </View>
        )}
      </Pressable>
    );
  };

  const section = (key: Section, title: string, list: UnitGroup[], hint?: string) =>
    list.length > 0 ? (
      <View key={key}>
        <Pressable onPress={() => setClosed((c) => ({ ...c, [key]: !c[key] }))} style={styles.section} accessibilityRole="button" accessibilityState={{ expanded: !closed[key] }}>
          <Text style={styles.sectionText}>{title}</Text>
          <View style={styles.sectionRight}>
            {hint ? <Text style={styles.sectionHint}>{hint}</Text> : null}
            <Ionicons name={closed[key] ? 'chevron-down' : 'chevron-up'} size={18} color={colors.muted} />
          </View>
        </Pressable>
        {!closed[key] ? <View style={styles.grid}>{list.map(tile)}</View> : null}
      </View>
    ) : null;

  return (
    <Screen title="Escolha a unidade" eyebrow={building?.name ?? ''} tab refreshing={work.routeLoading} onRefresh={() => void work.reloadRoute()}>
      <OfflineBanner staleAt={work.staleAt} waiting={work.waiting} noun={['leitura guardada', 'leituras guardadas']} />
      {!building ? (
        <Card onPress={() => router.push('/escolher' as Href)}>
          <Body>Escolha o prédio para ver os relógios.</Body>
        </Card>
      ) : work.routeError ? (
        <ErrorBox error={work.routeError} onRetry={() => void work.reloadRoute()} />
      ) : !route ? (
        <Loading />
      ) : (
        <>
          <View style={styles.seg} accessibilityRole="radiogroup">
            {[...kinds, ...(kinds.length > 1 ? (['all'] as const) : [])].map((k) => {
              const on = k === current;
              return (
                <Pressable key={k} onPress={() => setScope(k)} accessibilityRole="radio" accessibilityState={{ selected: on }} style={[styles.segItem, on && styles.segOn]}>
                  <View style={styles.segHead}>
                    {k !== 'all' ? <Ionicons name={kindTone[k].icon} size={14} color={kindTone[k].fg} /> : null}
                    <Text style={[styles.segText, on && styles.segTextOn]}>{k === 'all' ? both : KIND_LABEL[k]}</Text>
                  </View>
                  <Text style={styles.segCount}>{scopeCount(k)}</Text>
                </Pressable>
              );
            })}
          </View>
          <View style={styles.searchRow}>
            <View style={styles.search}>
              <Ionicons name="search" size={18} color={colors.faint} />
              <TextInput
                value={q}
                onChangeText={setQ}
                placeholder="Buscar unidade ou bloco"
                placeholderTextColor={colors.faint}
                style={styles.searchInput}
                autoCorrect={false}
                accessibilityLabel="Buscar unidade ou bloco"
              />
            </View>
            <Pressable
              onPress={() => setOrder((o) => (o === 'up' ? 'down' : 'up'))}
              style={({ pressed }) => [styles.order, pressed && { opacity: 0.7 }]}
              accessibilityRole="button"
              accessibilityLabel={order === 'up' ? 'Ordem: do térreo para cima. Toque para do alto para baixo' : 'Ordem: do alto para baixo. Toque para do térreo para cima'}
            >
              <Ionicons name={order === 'up' ? 'arrow-up' : 'arrow-down'} size={20} color={colors.brand} />
            </Pressable>
          </View>
          <View style={styles.bar} accessible accessibilityLabel={`${read} de ${meters.length} lidos, ${percent}%`}>
            <View style={[styles.barFill, { width: `${percent}%` }]} />
          </View>
          {groups.length === 0 ? <Empty text={q.trim() ? 'Nenhuma unidade com esse número ou bloco.' : 'Nenhum relógio neste prédio.'} /> : null}
          {section('todo', `Faltam ${count(todo.length, 'unidade', 'unidades')}`, todo, order === 'up' ? 'Do térreo para cima' : 'Do alto para baixo')}
          {section('done', `Lidas (${done.length})`, done)}
          {pending.length > 0 ? <Button title={`Enviar ${count(pending.length, 'leitura', 'leituras')} ao ERP`} onPress={() => void send()} busy={sending} /> : null}
        </>
      )}
      <UnitSheet
        group={sheet}
        building={building?.name ?? ''}
        status={statusText}
        state={state}
        onClose={() => setSheet(null)}
        onPick={(m) => {
          setSheet(null);
          void openMeter(m);
        }}
        onSkip={(g) => {
          setSheet(null);
          skipUnit(g);
        }}
      />
    </Screen>
  );
}

const styles = StyleSheet.create({
  seg: { flexDirection: 'row', backgroundColor: '#e6eeea', borderRadius: 14, padding: 4, gap: 3 },
  segItem: { flex: 1, minHeight: 48, borderRadius: 11, alignItems: 'center', justifyContent: 'center', gap: 1 },
  segOn: { backgroundColor: colors.surface, shadowColor: '#000', shadowOpacity: 0.1, shadowRadius: 4, shadowOffset: { width: 0, height: 1 }, elevation: 1 },
  segHead: { flexDirection: 'row', alignItems: 'center', gap: 5 },
  segText: { fontFamily: fonts.semibold, fontSize: 14.5, color: colors.muted },
  segTextOn: { color: colors.text },
  segCount: { fontFamily: fonts.regular, fontSize: 11.5, color: colors.muted },
  searchRow: { flexDirection: 'row', gap: space[2] },
  search: {
    flex: 1,
    height: 46,
    borderRadius: 13,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surface,
    paddingHorizontal: space[3],
    flexDirection: 'row',
    alignItems: 'center',
    gap: space[2],
  },
  searchInput: { flex: 1, height: '100%', fontFamily: fonts.regular, fontSize: 16, color: colors.text },
  order: { width: 46, height: 46, borderRadius: 13, backgroundColor: colors.brandSoft, alignItems: 'center', justifyContent: 'center' },
  bar: { height: 6, borderRadius: radius.pill, backgroundColor: '#e3eae6', overflow: 'hidden' },
  barFill: { height: '100%', borderRadius: radius.pill, backgroundColor: colors.brand },
  section: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: space[2], paddingHorizontal: 2 },
  sectionText: { fontFamily: fonts.bold, fontSize: 15.5, color: colors.text },
  sectionRight: { flexDirection: 'row', alignItems: 'center', gap: space[2] },
  sectionHint: { fontFamily: fonts.regular, fontSize: 12.5, color: colors.muted },
  grid: { flexDirection: 'row', flexWrap: 'wrap', columnGap: '2%', rowGap: 9, marginBottom: space[2] },
  tile: { width: '23.5%', minHeight: 78, borderWidth: 1.5, borderRadius: 16, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 4, paddingVertical: 6 },
  tileMain: { fontFamily: fonts.bold, fontSize: 21, color: colors.text, letterSpacing: -0.3 },
  tileSub: { fontFamily: fonts.semibold, fontSize: 10, color: colors.muted },
  tileState: { fontFamily: fonts.semibold, fontSize: 11, marginTop: 2 },
  halves: { flexDirection: 'row', gap: 5, marginTop: 7, alignSelf: 'stretch', paddingHorizontal: 4 },
  half: { flex: 1, height: 22, borderRadius: 7, alignItems: 'center', justifyContent: 'center' },
});
