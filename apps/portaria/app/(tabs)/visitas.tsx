import Ionicons from '@expo/vector-icons/Ionicons';
import { router } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { ApiError } from '../../src/api/client';
import type { Visits } from '../../src/api/portaria';
import { useAuth, useGuard } from '../../src/auth/AuthContext';
import { initials, kindLabel, nowTime, timeInside, unitShort } from '../../src/lib/portaria';
import { usePortaria } from '../../src/lib/usePortaria';
import { colors, fonts, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { HeaderAction, ListCard, ListRow, MainButton, SectionLabel, Sheet, SheetCancel, UnitTile } from '../../src/ui/blocks';
import { Columns, ErrorBox, Loading, Screen } from '../../src/ui/kit';

type Inside = Visits['inside'][number];

/**
 * Quem está no prédio agora (com a saída) e as visitas que os moradores avisaram para hoje.
 * Visual de 07/12 (ADR 0795): "+ Chegou" no topo, hora de entrada à esquerda, saída numa folha de baixo.
 */
export default function VisitsTab() {
  const { api } = useAuth();
  const guard = useGuard();
  const visits = usePortaria((a) => a.visits());
  const [leaving, setLeaving] = useState<Inside | null>(null);
  const [busy, setBusy] = useState(false);
  const v = visits.data;

  async function leave() {
    if (!leaving) return;
    setBusy(true);
    try {
      const r = await guard(() => api.leave(leaving.id));
      setLeaving(null);
      dialog.toast(`Saída às ${r.left_time}`);
      await visits.reload();
    } catch (e) {
      await dialog.notice({ title: 'Não deu certo', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen
      tab
      title="Visitas"
      subtitle={v ? `${v.today_total} ${v.today_total === 1 ? 'entrada' : 'entradas'} hoje` : undefined}
      right={<HeaderAction label="Chegou" onPress={() => router.push('/buscar?para=visita')} />}
      refreshing={visits.refreshing}
      onRefresh={visits.reload}
    >
      {visits.loading ? <Loading /> : visits.error ? <ErrorBox error={visits.error} onRetry={visits.reload} /> : v ? (
        <Columns>
          <View style={{ gap: space[2] }}>
            <SectionLabel count={v.inside.length}>No prédio agora</SectionLabel>
            <ListCard>
              {v.inside.length === 0 ? (
                <ListRow left={<UnitTile icon="walk" />} title="Ninguém de fora no prédio agora" />
              ) : (
                v.inside.map((p) => (
                  <ListRow
                    key={p.id}
                    left={
                      <View style={styles.time}>
                        <Text style={styles.timeText}>{p.entered_time}</Text>
                        <Text style={styles.timeLabel}>entrou</Text>
                      </View>
                    }
                    title={p.name}
                    subtitle={[kindLabel(p.kind), p.unit ?? 'área comum', p.plate].filter(Boolean).join(' · ')}
                    right={
                      <Pressable onPress={() => setLeaving(p)} accessibilityRole="button" accessibilityLabel={`Saída de ${p.name}`} style={({ pressed }) => [styles.exit, pressed && { opacity: 0.7 }]}>
                        <Ionicons name="exit-outline" size={17} color={colors.brandStrong} />
                        <Text style={styles.exitText}>Saiu</Text>
                      </Pressable>
                    }
                  />
                ))
              )}
            </ListCard>
          </View>
          <View style={{ gap: space[2] }}>
            <SectionLabel count={v.expected.length} tone="success">
              Previstas para hoje
            </SectionLabel>
            <ListCard>
              {v.expected.length === 0 ? (
                <ListRow left={<UnitTile icon="calendar-outline" tone="success" />} title="Nenhum morador avisou visita para hoje" />
              ) : (
                v.expected.map((e) => (
                  <ListRow
                    key={e.id}
                    left={<UnitTile text={unitShort(e.unit)} tone="success" />}
                    title={e.name}
                    subtitle={e.notes ?? e.unit}
                    right={<Text style={styles.arrived}>Chegou</Text>}
                    onPress={() => router.push(`/unidade/${e.unit_id}?para=visita&prevista=${e.id}`)}
                    accessibilityLabel={`${e.name} chegou`}
                  />
                ))
              )}
            </ListCard>
          </View>
        </Columns>
      ) : null}
      <Sheet visible={!!leaving} onClose={() => setLeaving(null)}>
        {leaving ? (
          <>
            <View style={styles.sheetHead}>
              <View style={styles.sheetAvatar}>
                <Text style={styles.sheetInitials}>{initials(leaving.name)}</Text>
              </View>
              <View style={{ flex: 1 }}>
                <Text style={styles.sheetTitle}>Saída de {leaving.name}</Text>
                <Text style={styles.sheetSub}>{[kindLabel(leaving.kind), leaving.unit, leaving.plate].filter(Boolean).join(' · ')}</Text>
              </View>
            </View>
            <View style={styles.times}>
              {[
                [leaving.entered_time, 'entrou'],
                [nowTime(), 'sai agora'],
                [timeInside(leaving.entered_time) || '—', 'no prédio'],
              ].map(([a, b], i) => (
                <View key={b} style={[styles.timesItem, i > 0 && styles.timesDivider]}>
                  <Text style={[styles.timesValue, i === 1 && { color: colors.brandStrong }]}>{a}</Text>
                  <Text style={styles.timesLabel}>{b}</Text>
                </View>
              ))}
            </View>
            <MainButton icon="exit-outline" title={`Marcar saída às ${nowTime()}`} onPress={leave} busy={busy} />
            <SheetCancel onPress={() => setLeaving(null)} />
          </>
        ) : null}
      </Sheet>
    </Screen>
  );
}

const styles = StyleSheet.create({
  time: { width: 50, alignItems: 'center' },
  timeText: { fontFamily: fonts.bold, fontSize: 15, color: colors.text },
  timeLabel: { fontFamily: fonts.regular, fontSize: 11, color: colors.faint },
  exit: { flexDirection: 'row', alignItems: 'center', gap: 6, height: 38, paddingHorizontal: 12, borderRadius: 12, borderWidth: 1.5, borderColor: colors.accentLine },
  exitText: { fontFamily: fonts.semibold, fontSize: 14, color: colors.brandStrong },
  arrived: { fontFamily: fonts.semibold, fontSize: 14, color: colors.brandStrong },
  sheetHead: { flexDirection: 'row', alignItems: 'center', gap: space[3] },
  sheetAvatar: { width: 52, height: 52, borderRadius: 26, backgroundColor: colors.brandSoft, alignItems: 'center', justifyContent: 'center' },
  sheetInitials: { fontFamily: fonts.bold, fontSize: 18, color: colors.brandStrong },
  sheetTitle: { fontFamily: fonts.bold, fontSize: 20, color: colors.text },
  sheetSub: { fontFamily: fonts.regular, fontSize: 13.5, color: colors.muted, marginTop: 2 },
  times: { flexDirection: 'row', backgroundColor: colors.canvas, borderRadius: 16, paddingVertical: space[3] },
  timesItem: { flex: 1, alignItems: 'center' },
  timesDivider: { borderLeftWidth: StyleSheet.hairlineWidth, borderLeftColor: colors.border },
  timesValue: { fontFamily: fonts.bold, fontSize: 20, color: colors.text },
  timesLabel: { fontFamily: fonts.regular, fontSize: 12, color: colors.muted },
});
