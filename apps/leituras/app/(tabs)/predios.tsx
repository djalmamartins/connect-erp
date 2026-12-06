import Ionicons from '@expo/vector-icons/Ionicons';
import { router, type Href } from 'expo-router';
import { useMemo, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import type { Kind, Meter } from '../../src/api/leituras';
import { useWork } from '../../src/lib/WorkContext';
import { byUnit, formatReading, issueTag, KIND_LABEL, meterKey, type MeterState } from '../../src/lib/reading';
import { colors, fonts, radius, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Body, Button, Card, Empty, ErrorBox, Loading, Screen } from '../../src/ui/kit';
import { Chips, Tag } from '../../src/ui/parts';

type Filter = 'all' | 'todo' | 'look';

const STATE_ICON: Record<MeterState, { icon: 'checkmark' | 'cloud-upload-outline' | 'alert' | 'remove' | 'ellipse-outline'; fg: string; bg: string }> = {
  done: { icon: 'checkmark', fg: colors.success, bg: colors.successSoft },
  pending: { icon: 'cloud-upload-outline', fg: colors.info, bg: colors.infoSoft },
  failed: { icon: 'alert', fg: colors.danger, bg: colors.dangerSoft },
  skipped: { icon: 'remove', fg: colors.danger, bg: colors.dangerSoft },
  todo: { icon: 'ellipse-outline', fg: colors.faint, bg: colors.surfaceMuted },
};

/** Prédio: relógio por relógio do tipo escolhido, com as feitas, as para olhar, as puladas e as que faltam (ADR 0695). */
export default function Predio() {
  const work = useWork();
  const { route, building, competence } = work;
  const kinds = useMemo(() => (route ? (Object.keys(route.kinds) as Kind[]) : []), [route]);
  const [kind, setKind] = useState<Kind | null>(null);
  const [filter, setFilter] = useState<Filter>('all');
  const [sending, setSending] = useState(false);
  const current = kind && kinds.includes(kind) ? kind : (kinds[0] ?? null);

  const item = (m: Meter) => work.queue.items.find((i) => i.key === meterKey(m.meter_id, competence));
  const look = (m: Meter) => m.issues.length > 0 || item(m)?.flagged === true || work.meterState(m) === 'failed';
  // Na ordem do caminho (unidade por unidade, ADR 0785).
  const meters = byUnit(route?.meters ?? []).filter((m) => m.kind === current);
  const shown = meters.filter((m) => (filter === 'all' ? true : filter === 'todo' ? work.meterState(m) === 'todo' : look(m)));
  const pending = work.pendingFor(building?.id ?? null);

  async function send() {
    setSending(true);
    try {
      const summary = await work.sendAll(building?.id ?? null);
      router.push({ pathname: '/enviado', params: { ...summary, kind: current ?? '' } } as unknown as Href);
    } finally {
      setSending(false);
    }
  }

  async function openMeter(m: Meter) {
    const state = work.meterState(m);
    if (state === 'skipped') {
      const skipInfo = work.queue.skips.find((s) => s.key === meterKey(m.meter_id, competence));
      const choice = await dialog.choose({
        title: `${m.unit_label} foi pulado`,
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

  const subtitle = (m: Meter): string => {
    const local = item(m);
    if (local) {
      return local.error ? `Não foi: ${local.error}` : `${formatReading(m.previous_reading)} → ${local.input.reading} · esperando envio`;
    }
    if (m.reading) return `${formatReading(m.previous_reading)} → ${formatReading(m.reading.reading)} · ${formatReading(m.reading.consumption)} ${m.unit}`;
    const skipInfo = work.queue.skips.find((s) => s.key === meterKey(m.meter_id, competence));
    if (skipInfo) return skipInfo.reason;
    return `Falta · nº ${m.number}${m.where ? ` · ${m.where}` : ''}`;
  };

  return (
    <Screen title={current ? `${KIND_LABEL[current]}` : 'Prédio'} eyebrow={building?.name ?? ''} tab refreshing={work.routeLoading} onRefresh={() => void work.reloadRoute()}>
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
          {kinds.length > 1 && current ? <Chips options={kinds.map((k) => ({ value: k, label: KIND_LABEL[k] }))} value={current} onChange={setKind} /> : null}
          <Chips
            options={[
              { value: 'all', label: `Todos ${meters.length}` },
              { value: 'todo', label: `Faltam ${meters.filter((m) => work.meterState(m) === 'todo').length}` },
              { value: 'look', label: `Para olhar ${meters.filter(look).length}` },
            ]}
            value={filter}
            onChange={setFilter}
          />
          {shown.length === 0 ? <Empty text={filter === 'todo' ? 'Nenhum relógio faltando.' : filter === 'look' ? 'Nada fora do normal.' : 'Nenhum relógio deste tipo.'} /> : null}
          {shown.length > 0 ? (
            <Card style={styles.list}>
              {shown.map((m, index) => {
                const state = work.meterState(m);
                const s = STATE_ICON[look(m) && state === 'done' ? 'done' : state];
                const flagged = look(m) && state !== 'failed';
                const issue = m.issues[0];
                return (
                  <Pressable
                    key={m.meter_id}
                    onPress={() => void openMeter(m)}
                    accessibilityRole="button"
                    accessibilityLabel={`${m.unit_label}, ${subtitle(m)}`}
                    style={({ pressed }) => [styles.row, index > 0 && styles.rowLine, pressed && { opacity: 0.6 }]}
                  >
                    <View style={[styles.state, { backgroundColor: flagged ? colors.warningSoft : s.bg }]}>
                      <Ionicons name={flagged ? 'alert' : s.icon} size={15} color={flagged ? colors.warning : s.fg} />
                    </View>
                    <View style={{ flex: 1 }}>
                      <Text style={styles.unit}>{m.unit_label || `Relógio ${m.number}`}</Text>
                      <Text style={styles.sub} numberOfLines={2}>
                        {subtitle(m)}
                      </Text>
                    </View>
                    {issue ? <Tag text={issueTag(issue, m.reading?.consumption ?? null, m.average)} tone="warning" /> : null}
                    {!issue && item(m)?.flagged ? <Tag text="fora do normal" tone="warning" /> : null}
                    {state === 'skipped' ? <Tag text="pulado" tone="danger" /> : null}
                  </Pressable>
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
  sub: { fontFamily: fonts.regular, fontSize: 13, color: colors.muted },
});
