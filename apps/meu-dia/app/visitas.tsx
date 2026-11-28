import { Ionicons } from '@expo/vector-icons';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { ApiError } from '../src/api/client';
import type { Person } from '../src/api/team';
import { useAuth } from '../src/auth/AuthContext';
import { cycleHeadline, VISIT_STATUS, visitSubtitle } from '../src/lib/repeat';
import { useResource } from '../src/lib/useResource';
import { colors, fonts, radius, space } from '../src/theme';
import { dialog } from '../src/ui/Dialog';
import { Body, Button, Card, Choice, Empty, ErrorBox, IconRow, Loading, Screen, SectionTitle } from '../src/ui/kit';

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
 */
export default function Visits() {
  const { api, me } = useAuth();
  const [period, setPeriod] = useState<string | undefined>(undefined);
  const cycle = useResource(() => api.visitCycle(period), [period]);
  const [team, setTeam] = useState<Person[]>([]);
  const [assignee, setAssignee] = useState<number | null>(null);
  const [perDay, setPerDay] = useState(3);
  const [busy, setBusy] = useState(false);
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
      await cycle.reload();
    } catch (e) {
      await dialog.notice({ title: 'Não deu para agendar', message: e instanceof ApiError ? (Object.values(e.fields)[0] ?? e.message) : 'Tente de novo.', tone: 'error' });
    } finally {
      setBusy(false);
    }
  }

  if (cycle.loading && !c) return <Loading />;

  const people = [{ value: me?.id ?? 0, label: 'Eu' }, ...team.filter((p) => p.id !== me?.id).map((p) => ({ value: p.id, label: p.name }))];

  return (
    <Screen back title="Visitas da quinzena" subtitle={c?.period.label} refreshing={cycle.refreshing} onRefresh={cycle.reload}>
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
            <Text style={styles.heroTitle}>{c.period.closed ? 'Fechamento' : `${c.summary.percent}% visitados`}</Text>
            <View style={styles.track}>
              <View style={[styles.fill, { width: `${c.summary.percent}%` }]} />
            </View>
            <Text style={styles.heroText}>{cycleHeadline(c)}</Text>
          </View>

          {c.can_schedule ? (
            <Card style={{ gap: space[3] }}>
              <Body>
                {c.summary.missing} {c.summary.missing === 1 ? 'prédio ainda não tem' : 'prédios ainda não têm'} visita marcada nesta quinzena.
              </Body>
              {me?.can_see_team && team.length > 0 ? <Choice label="Quem vai" options={people} value={assignee ?? me.id} onChange={(v) => setAssignee(v === me.id ? null : v)} /> : null}
              <Choice label="Visitas por dia" options={[2, 3, 4, 5].map((n) => ({ value: n, label: String(n) }))} value={perDay} onChange={setPerDay} />
              <Button title="Agendar os que faltam" onPress={schedule} busy={busy} />
            </Card>
          ) : null}

          <SectionTitle>{c.period.closed ? 'Como fechou' : 'Prédios'}</SectionTitle>
          {c.rows.length === 0 ? <Empty text="Nenhum condomínio ativo no seu acesso." /> : null}
          {c.rows.map((row) => {
            const st = VISIT_STATUS[row.status];
            const tint = TINT[st.tone];
            return (
              <IconRow
                key={row.condominium_id}
                icon={st.icon}
                tint={tint.fg}
                bg={tint.bg}
                title={row.condominium}
                subtitle={visitSubtitle(row)}
                onPress={() => router.push({ pathname: '/visita/[id]', params: { id: String(row.condominium_id), open: row.open_inspection_id ? String(row.open_inspection_id) : '' } })}
                accessibilityLabel={`${row.condominium}: ${visitSubtitle(row)}. Toque para ver o painel da visita`}
              />
            );
          })}
          <Body muted>Conta como feita a vistoria concluída no prédio dentro da quinzena, ou a visita marcada e concluída.</Body>
        </>
      ) : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  nav: { flexDirection: 'row', justifyContent: 'space-between', gap: space[2] },
  navBtn: { flexDirection: 'row', alignItems: 'center', gap: 4, paddingVertical: space[2], paddingHorizontal: space[3], borderRadius: radius.pill, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border },
  navText: { fontFamily: fonts.semibold, color: colors.brandStrong, fontSize: 14 },
  hero: { backgroundColor: colors.sidebar, borderRadius: radius.lg, padding: space[4], gap: space[2] },
  heroTitle: { fontFamily: fonts.bold, color: colors.onBrand, fontSize: 20 },
  heroText: { fontFamily: fonts.medium, color: colors.sidebarInk, fontSize: 14 },
  track: { height: 8, borderRadius: radius.pill, backgroundColor: 'rgba(255,255,255,0.15)', overflow: 'hidden' },
  fill: { height: '100%', backgroundColor: colors.accent },
});
