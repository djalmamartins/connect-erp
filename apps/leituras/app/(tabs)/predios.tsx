import Ionicons from '@expo/vector-icons/Ionicons';
import { router, type Href } from 'expo-router';
import { useMemo, useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import type { Meter } from '../../src/api/leituras';
import { useWork } from '../../src/lib/WorkContext';
import { formatReading, groupByUnit, issueTag, KIND_LABEL, matchUnit, meterKey, type MeterState } from '../../src/lib/reading';
import { colors, controlHeight, fonts, radius, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Body, Button, Card, Empty, ErrorBox, Loading, Screen } from '../../src/ui/kit';
import { OfflineBanner } from '../../src/ui/OfflineBanner';
import { Chips, Tag } from '../../src/ui/parts';

type Filter = 'all' | 'todo' | 'look';
type Order = 'up' | 'down';

const STATE_ICON: Record<MeterState, { icon: 'checkmark' | 'cloud-upload-outline' | 'alert' | 'remove' | 'ellipse-outline'; fg: string; bg: string }> = {
  done: { icon: 'checkmark', fg: colors.success, bg: colors.successSoft },
  pending: { icon: 'cloud-upload-outline', fg: colors.info, bg: colors.infoSoft },
  failed: { icon: 'alert', fg: colors.danger, bg: colors.dangerSoft },
  skipped: { icon: 'remove', fg: colors.danger, bg: colors.dangerSoft },
  todo: { icon: 'ellipse-outline', fg: colors.faint, bg: colors.surfaceMuted },
};

/**
 * Prédio (ADR 0695, 0787): as unidades com os relógios de cada uma (Água, Gás, Energia). A pessoa escolhe qual ler, na
 * ordem em que anda pelo prédio: do térreo para cima ou do alto para baixo, e busca pelo número da unidade.
 */
export default function Predio() {
  const work = useWork();
  const { route, building, competence } = work;
  const [order, setOrder] = useState<Order>('up');
  const [filter, setFilter] = useState<Filter>('all');
  const [q, setQ] = useState('');
  const [sending, setSending] = useState(false);

  const item = (m: Meter) => work.queue.items.find((i) => i.key === meterKey(m.meter_id, competence));
  const look = (m: Meter) => m.issues.length > 0 || item(m)?.flagged === true || work.meterState(m) === 'failed';
  const meters = route?.meters ?? [];
  const groups = useMemo(() => groupByUnit(meters, order), [meters, order]);
  const pass = (m: Meter) => (filter === 'all' ? true : filter === 'todo' ? work.meterState(m) === 'todo' : look(m));
  const shown = groups.filter((g) => matchUnit(g, q) && g.meters.some(pass));
  const pending = work.pendingFor(building?.id ?? null);
  const todoUnits = groups.filter((g) => g.meters.some((m) => work.meterState(m) === 'todo')).length;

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
    const state = work.meterState(m);
    if (state === 'skipped') {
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

  const detail = (m: Meter): string => {
    const local = item(m);
    if (local) return local.error ? 'não foi' : local.input.reading;
    if (m.reading) return formatReading(m.reading.reading);
    const skipInfo = work.queue.skips.find((s) => s.key === meterKey(m.meter_id, competence));
    if (skipInfo) return 'pulado';
    return 'falta';
  };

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
          <TextInput
            value={q}
            onChangeText={setQ}
            placeholder="Buscar unidade (ex.: 1001)"
            placeholderTextColor={colors.faint}
            style={styles.search}
            keyboardType="default"
            autoCorrect={false}
            accessibilityLabel="Buscar unidade"
          />
          <Chips
            options={[
              { value: 'up', label: 'Do térreo para cima' },
              { value: 'down', label: 'Do alto para baixo' },
            ]}
            value={order}
            onChange={setOrder}
          />
          <Chips
            options={[
              { value: 'all', label: `Todas ${groups.length}` },
              { value: 'todo', label: `Faltam ${todoUnits}` },
              { value: 'look', label: `Para olhar ${groups.filter((g) => g.meters.some(look)).length}` },
            ]}
            value={filter}
            onChange={setFilter}
          />
          {shown.length === 0 ? <Empty text={q.trim() ? 'Nenhuma unidade com esse número.' : filter === 'todo' ? 'Nenhum relógio faltando.' : filter === 'look' ? 'Nada fora do normal.' : 'Nenhum relógio neste prédio.'} /> : null}
          {shown.length > 0 ? (
            <Card style={styles.list}>
              {shown.map((g, index) => {
                const issue = g.meters.map((m) => m.issues[0]).find(Boolean);
                const issueMeter = g.meters.find((m) => m.issues.length > 0) ?? null;
                return (
                  <View key={g.key} style={[styles.row, index > 0 && styles.rowLine]}>
                    <View style={{ flex: 1, gap: 6 }}>
                      <View style={styles.unitLine}>
                        <Text style={styles.unit}>{g.label}</Text>
                        {issue && issueMeter ? <Tag text={issueTag(issue, issueMeter.reading?.consumption ?? null, issueMeter.average)} tone="warning" /> : null}
                      </View>
                      <View style={styles.kinds}>
                        {g.meters.map((m) => {
                          const state = work.meterState(m);
                          const flagged = look(m) && state !== 'failed';
                          const s = STATE_ICON[state];
                          return (
                            <Pressable
                              key={m.meter_id}
                              onPress={() => void openMeter(m)}
                              accessibilityRole="button"
                              accessibilityLabel={`${g.label}, ${KIND_LABEL[m.kind]}: ${detail(m)}`}
                              style={({ pressed }) => [styles.kind, { backgroundColor: flagged ? colors.warningSoft : s.bg }, pressed && { opacity: 0.6 }]}
                            >
                              <Ionicons name={flagged ? 'alert' : s.icon} size={14} color={flagged ? colors.warning : s.fg} />
                              <Text style={styles.kindText}>{KIND_LABEL[m.kind]}</Text>
                              <Text style={styles.kindSub}>{detail(m)}</Text>
                            </Pressable>
                          );
                        })}
                      </View>
                    </View>
                  </View>
                );
              })}
            </Card>
          ) : null}
          {pending.length > 0 ? <Button title={`Enviar ${pending.length} leitura(s) ao ERP`} onPress={() => void send()} busy={sending} /> : null}
        </>
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  list: { paddingVertical: space[1] },
  row: { flexDirection: 'row', alignItems: 'center', gap: space[3], paddingVertical: space[3] },
  rowLine: { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.border },
  state: { width: 28, height: 28, borderRadius: radius.pill, alignItems: 'center', justifyContent: 'center' },
  unit: { fontFamily: fonts.semibold, fontSize: 16, color: colors.text },
  unitLine: { flexDirection: 'row', alignItems: 'center', gap: space[2], flexWrap: 'wrap' },
  kinds: { flexDirection: 'row', gap: space[2], flexWrap: 'wrap' },
  kind: { flexDirection: 'row', alignItems: 'center', gap: 6, borderRadius: radius.pill, paddingHorizontal: 12, paddingVertical: 8, minHeight: 40 },
  kindText: { fontFamily: fonts.semibold, fontSize: 14, color: colors.text },
  kindSub: { fontFamily: fonts.regular, fontSize: 12, color: colors.muted },
  search: {
    height: controlHeight,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surface,
    paddingHorizontal: space[3],
    fontFamily: fonts.regular,
    fontSize: 16,
    color: colors.text,
  },
});
