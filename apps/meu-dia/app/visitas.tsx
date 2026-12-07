import { Ionicons } from '@expo/vector-icons';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { ApiError } from '../src/api/client';
import type { Person } from '../src/api/team';
import { useAuth } from '../src/auth/AuthContext';
import { dayKey } from '../src/lib/day';
import { cycleHeadline, VISIT_STATUS, visitBadge, visitLine, visitSubtitle } from '../src/lib/repeat';
import { useResource } from '../src/lib/useResource';
import { colors, fonts, radius, space } from '../src/theme';
import { dialog } from '../src/ui/Dialog';
import { Body, Button, Choice, Empty, ErrorBox, Loading, Screen } from '../src/ui/kit';
import { ProgressRing } from '../src/ui/ProgressRing';

const TINT = {
  success: { fg: colors.success, bg: colors.successSoft },
  info: { fg: colors.info, bg: colors.infoSoft },
  muted: { fg: colors.muted, bg: colors.surfaceMuted },
  danger: { fg: colors.danger, bg: colors.dangerSoft },
  warning: { fg: colors.warning, bg: colors.warningSoft },
} as const;

/**
 * Visitas da quinzena (ADR 0689, GET /my-day/visit-cycle): todos os prédios do seu acesso, o que já foi visitado na
 * quinzena (1 a 15 e 16 ao fim do mês), o que está marcado e o que falta, com "Agendar os que faltam" e o fechamento
 * das quinzenas que passaram. Concluir a vistoria pelo app fecha o prédio.
 * Desenho de 07/12 (ADR 0794): anel no resumo, prédios numa lista com o selo da visita e Agendar numa barra embaixo.
 */
export default function Visits() {
  const { api, me } = useAuth();
  const [period, setPeriod] = useState<string | undefined>(undefined);
  const cycle = useResource(() => api.visitCycle(period), [period]);
  const [team, setTeam] = useState<Person[]>([]);
  const [assignee, setAssignee] = useState<number | null>(null);
  const [perDay, setPerDay] = useState(3);
  const [busy, setBusy] = useState(false);
  const [planning, setPlanning] = useState(false);
  const c = cycle.data;

  useEffect(() => {
    if (me?.can_see_team) api.team().then(setTeam, () => setTeam([]));
  }, [api, me?.can_see_team]);

  async function schedule() {
    if (!c) return;
    const who = assignee && assignee !== me?.id ? team.find((p) => p.id === assignee)?.name : null;
    const ok = await dialog.confirm({
      title: 'Agendar os que faltam?',
      message: `${c.summary.missing} ${c.summary.missing === 1 ? 'visita' : 'visitas'} ${who ? `para ${who}` : 'para você'}, até ${perDay} por dia a partir das 09:00, nos dias úteis que restam da quinzena. Dá para adiar cada uma depois.`,
      confirm: 'Agendar',
      tone: 'info',
    });
    if (!ok) return;
    setBusy(true);
    try {
      const r = await api.scheduleVisits({ period: c.period.key, per_day: perDay, ...(assignee && assignee !== me?.id ? { assigned_to: assignee } : {}) });
      dialog.toast(`${r.created} ${r.created === 1 ? 'visita agendada' : 'visitas agendadas'}`);
      setPlanning(false);
      await cycle.reload();
    } catch (e) {
      await dialog.notice({ title: 'Não deu para agendar', message: e instanceof ApiError ? (Object.values(e.fields)[0] ?? e.message) : 'Tente de novo.', tone: 'error' });
    } finally {
      setBusy(false);
    }
  }

  if (cycle.loading && !c) return <Loading />;

  const people = [{ value: me?.id ?? 0, label: 'Eu' }, ...team.filter((p) => p.id !== me?.id).map((p) => ({ value: p.id, label: p.name }))];
  const today = dayKey(new Date());
  const canPlan = !!c && c.can_schedule && !c.period.closed && c.summary.missing > 0;

  return (
    <Screen
      back
      title="Visitas da quinzena"
      eyebrow={c?.period.label}
      refreshing={cycle.refreshing}
      onRefresh={cycle.reload}
      footer={
        canPlan ? (
          // Agendar os que faltam numa barra embaixo (ADR 0794); as escolhas abrem nela mesma.
          <View style={styles.plan}>
            {planning ? (
              <View style={{ gap: space[3] }}>
                {me?.can_see_team && team.length > 0 ? <Choice label="Quem vai" options={people} value={assignee ?? me.id} onChange={(v) => setAssignee(v === me.id ? null : v)} /> : null}
                <Choice label="Visitas por dia" options={[2, 3, 4, 5].map((n) => ({ value: n, label: String(n) }))} value={perDay} onChange={setPerDay} />
                <View style={{ flexDirection: 'row', gap: space[2] }}>
                  <View style={{ flex: 1 }}>
                    <Button title="Voltar" variant="secondary" onPress={() => setPlanning(false)} />
                  </View>
                  <View style={{ flex: 1.4 }}>
                    <Button title={`Agendar ${c!.summary.missing}`} onPress={schedule} busy={busy} />
                  </View>
                </View>
              </View>
            ) : (
              <View style={styles.planRow}>
                <View style={{ flex: 1 }}>
                  <Text style={styles.planTitle}>{c!.summary.missing === 1 ? '1 prédio sem visita' : `${c!.summary.missing} prédios sem visita`}</Text>
                  <Text style={styles.planSub}>Escolha quem vai e quantas por dia</Text>
                </View>
                <Pressable onPress={() => setPlanning(true)} accessibilityRole="button" accessibilityLabel="Agendar os que faltam" style={({ pressed }) => [styles.planBtn, pressed && { opacity: 0.8 }]}>
                  <Text style={styles.planBtnText}>Agendar</Text>
                </Pressable>
              </View>
            )}
          </View>
        ) : null
      }
    >
      {cycle.error && !c ? <ErrorBox error={cycle.error} onRetry={cycle.reload} /> : null}
      {c ? (
        <>
          <View style={styles.nav}>
            <Pressable onPress={() => setPeriod(c.period.previous)} style={styles.navBtn} accessibilityRole="button" accessibilityLabel="Quinzena anterior">
              <Ionicons name="chevron-back" size={18} color={colors.brandStrong} />
              <Text style={styles.navText}>Anterior</Text>
            </Pressable>
            {!c.period.current ? (
              <Pressable onPress={() => setPeriod(undefined)} style={styles.navBtn} accessibilityRole="button" accessibilityLabel="Voltar para a quinzena atual">
                <Text style={styles.navText}>Atual</Text>
              </Pressable>
            ) : null}
            <Pressable onPress={() => setPeriod(c.period.next)} style={styles.navBtn} accessibilityRole="button" accessibilityLabel="Próxima quinzena">
              <Text style={styles.navText}>Próxima</Text>
              <Ionicons name="chevron-forward" size={18} color={colors.brandStrong} />
            </Pressable>
          </View>

          <View style={styles.hero} accessibilityRole="summary" accessibilityLabel={cycleHeadline(c)}>
            <ProgressRing size={78} width={7} percent={c.summary.percent} color={colors.accent} track="rgba(255,255,255,0.16)">
              <Text style={styles.ringValue}>
                {c.summary.done}/{c.summary.total}
              </Text>
              <Text style={styles.ringLabel}>prédios</Text>
            </ProgressRing>
            <View style={{ flex: 1 }}>
              <Text style={styles.heroTitle}>{c.period.closed ? 'Fechamento' : `${c.summary.percent}% visitados`}</Text>
              <Text style={styles.heroText}>{cycleHeadline(c)}</Text>
            </View>
          </View>

          {c.rows.length === 0 ? <Empty text="Nenhum condomínio ativo no seu acesso." /> : null}
          {c.rows.length > 0 ? (
            <View style={styles.list}>
              {c.rows.map((row, i) => {
                const st = VISIT_STATUS[row.status];
                const tint = TINT[st.tone];
                const badge = visitBadge(row, today);
                const planned = row.status !== 'done' && !!row.visit;
                return (
                  <Pressable
                    key={row.condominium_id}
                    onPress={() => router.push({ pathname: '/visita/[id]', params: { id: String(row.condominium_id), open: row.open_inspection_id ? String(row.open_inspection_id) : '' } })}
                    accessibilityRole="button"
                    accessibilityLabel={`${row.condominium}: ${visitSubtitle(row)}. Toque para ver o painel da visita`}
                    style={({ pressed }) => [styles.row, i > 0 && styles.rowLine, pressed && { opacity: 0.7 }]}
                  >
                    <View style={[styles.rowIcon, { backgroundColor: planned ? colors.brandSoft : tint.bg }]}>
                      <Ionicons name={st.icon} size={18} color={planned ? colors.brand : tint.fg} />
                    </View>
                    <View style={{ flex: 1, minWidth: 0 }}>
                      <Text style={styles.rowTitle} numberOfLines={1}>
                        {row.condominium}
                      </Text>
                      <Text style={styles.rowSub} numberOfLines={1}>
                        {visitLine(row)}
                      </Text>
                    </View>
                    <View style={{ alignItems: 'flex-end', gap: 3 }}>
                      <Text style={[styles.badge, { color: planned ? colors.brand : tint.fg, backgroundColor: planned ? colors.brandSoft : tint.bg }]}>{badge}</Text>
                      {row.visit?.person && row.status !== 'done' ? <Text style={styles.who}>{row.visit.person.split(/\s+/)[0]}</Text> : null}
                    </View>
                  </Pressable>
                );
              })}
            </View>
          ) : null}
          <Body muted style={{ fontSize: 12.5 }}>Conta como feita a vistoria concluída no prédio dentro da quinzena, ou a visita marcada e concluída.</Body>
        </>
      ) : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  nav: { flexDirection: 'row', justifyContent: 'space-between', gap: space[2] },
  navBtn: { flexDirection: 'row', alignItems: 'center', gap: 4, paddingVertical: space[2], paddingHorizontal: space[3], borderRadius: radius.pill, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border },
  navText: { fontFamily: fonts.semibold, color: colors.brandStrong, fontSize: 14 },
  hero: { flexDirection: 'row', alignItems: 'center', gap: space[4], backgroundColor: colors.sidebar, borderRadius: radius.xl, padding: space[4] },
  ringValue: { fontFamily: fonts.bold, fontSize: 18, color: colors.onBrand, letterSpacing: -0.4 },
  ringLabel: { fontFamily: fonts.medium, fontSize: 10, color: colors.sidebarInk },
  heroTitle: { fontFamily: fonts.bold, color: colors.onBrand, fontSize: 18 },
  heroText: { fontFamily: fonts.medium, color: colors.sidebarInk, fontSize: 13, marginTop: 3 },
  list: { backgroundColor: colors.surface, borderRadius: radius.lg, borderWidth: 1, borderColor: colors.border, overflow: 'hidden' },
  row: { flexDirection: 'row', alignItems: 'center', gap: 11, paddingVertical: 11, paddingHorizontal: 12 },
  rowLine: { borderTopWidth: 1, borderTopColor: colors.surfaceMuted },
  rowIcon: { width: 36, height: 36, borderRadius: 11, alignItems: 'center', justifyContent: 'center' },
  rowTitle: { fontFamily: fonts.semibold, fontSize: 14.5, color: colors.text },
  rowSub: { fontFamily: fonts.regular, fontSize: 12, color: colors.muted },
  badge: { fontFamily: fonts.semibold, fontSize: 11.5, paddingHorizontal: 8, paddingVertical: 3, borderRadius: radius.pill, overflow: 'hidden' },
  who: { fontFamily: fonts.regular, fontSize: 11, color: colors.muted },
  plan: { backgroundColor: colors.surface, borderRadius: 18, borderWidth: 1, borderColor: colors.border, padding: space[3], shadowColor: '#121a31', shadowOpacity: 0.12, shadowRadius: 16, shadowOffset: { width: 0, height: 6 }, elevation: 4 },
  planRow: { flexDirection: 'row', alignItems: 'center', gap: space[3] },
  planTitle: { fontFamily: fonts.semibold, fontSize: 14, color: colors.text },
  planSub: { fontFamily: fonts.regular, fontSize: 12.5, color: colors.muted },
  planBtn: { height: 44, paddingHorizontal: space[4], borderRadius: 12, backgroundColor: colors.brand, alignItems: 'center', justifyContent: 'center' },
  planBtnText: { fontFamily: fonts.semibold, fontSize: 14.5, color: colors.onBrand },
});
