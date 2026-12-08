import Ionicons from '@expo/vector-icons/Ionicons';
import { router, type Href } from 'expo-router';
import { Image, Pressable, StyleSheet, Text, View } from 'react-native';
import { useAuth } from '../../src/auth/AuthContext';
import type { Kind } from '../../src/api/leituras';
import { useWork } from '../../src/lib/WorkContext';
import { competenceLabel, distanceLabel, groupByUnit, KIND_LABEL } from '../../src/lib/reading';
import { count, greeting } from '../../src/lib/format';
import { colors, fonts, kindTone, radius, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Body, Button, Card, ErrorBox, Loading, Screen } from '../../src/ui/kit';
import { OfflineBanner } from '../../src/ui/OfflineBanner';
import { Ring } from '../../src/ui/Ring';

const KINDS: Kind[] = ['agua', 'gas', 'energia'];

/** Início: o prédio achado pela localização, o que falta no mês por tipo e o próximo relógio (ADR 0695). */
export default function Inicio() {
  const work = useWork();
  const { building, buildings, route, competence } = work;
  const pending = work.pendingFor(building?.id ?? null);

  // Sem sequência (ADR 0788): quanto falta e a pessoa escolhe a unidade na aba Prédio.
  const missing = route ? route.meters.filter((m) => work.meterState(m) === 'todo').length : 0;
  const missingUnits = route ? groupByUnit(route.meters).filter((g) => g.meters.some((m) => work.meterState(m) === 'todo')).length : 0;
  // Progresso: o que o ERP já tem mais o que está guardado no celular esperando envio.
  const progress = (kind: Kind) => {
    const base = route?.kinds[kind] ?? building?.kinds[kind];
    if (!base) return undefined;
    const waiting = route ? route.meters.filter((m) => m.kind === kind && !m.reading && work.meterState(m) !== 'todo' && work.meterState(m) !== 'skipped').length : 0;
    return { total: base.total, done: base.done + waiting };
  };

  async function markHere() {
    const ok = await dialog.confirm({
      title: 'Guardar este lugar como o prédio?',
      message: 'Da próxima vez, o app abre este prédio sozinho quando você chegar aqui. Só vale para prédio que ainda não tem localização.',
      confirm: 'Guardar',
      tone: 'info',
      undo: true,
    });
    if (!ok) return;
    try {
      const result = await work.markHere();
      dialog.toast(result === 'saved' ? 'Localização do prédio guardada' : result === 'later' ? 'Guardada no celular: vai quando o sinal voltar' : 'O prédio já tinha localização');
    } catch {
      await dialog.notice({ title: 'Não deu para guardar', message: 'Confira a internet e a localização do celular e tente de novo.', tone: 'error' });
    }
  }

  const { me } = useAuth();
  const kinds = KINDS.filter((k) => progress(k));
  const total = kinds.reduce((sum, k) => sum + (progress(k)?.total ?? 0), 0);
  const done = kinds.reduce((sum, k) => sum + Math.min(progress(k)?.total ?? 0, progress(k)?.done ?? 0), 0);
  // Próximo prédio: o mais perto que ainda tem relógio sem leitura (a lista já vem do mais perto para o mais longe).
  const next = (buildings ?? []).find((b) => {
    if (b.id === building?.id || b.meters === 0) return false;
    const t = Object.values(b.kinds).reduce((sum, k) => sum + (k?.total ?? 0), 0);
    const d = Object.values(b.kinds).reduce((sum, k) => sum + (k?.done ?? 0), 0);
    return d < t;
  });

  return (
    <Screen
      title={me?.first_name ? `${greeting()}, ${me.first_name}` : greeting()}
      eyebrow={competenceLabel(competence)}
      right={<Image source={require('../../assets/intro-symbol.png')} style={styles.logo} resizeMode="contain" accessibilityLabel="Connect Condomínios" />}
      tab
      refreshing={work.routeLoading}
      onRefresh={() => {
        void work.refreshBuildings();
      }}
    >
      <OfflineBanner staleAt={work.staleAt} waiting={work.waiting} noun={['leitura guardada', 'leituras guardadas']} />
      {work.buildingsError ? <ErrorBox error={work.buildingsError} onRetry={() => void work.refreshBuildings()} /> : null}

      {/* Cartão do prédio (ADR 0793): onde a pessoa está, quanto já foi lido e um botão só para continuar. */}
      <View style={styles.hero}>
        <Pressable onPress={() => router.push('/escolher' as Href)} accessibilityRole="button" accessibilityLabel="Trocar o prédio" style={styles.heroTop}>
          <View style={styles.pin}>
            <Ionicons name={work.locating ? 'locate' : 'location'} size={19} color={HERO.accent} />
          </View>
          <View style={{ flex: 1 }}>
            {work.locating && !building ? (
              <Text style={styles.heroSmall}>Procurando o prédio mais perto…</Text>
            ) : building ? (
              <>
                <Text style={styles.heroSmall}>{[building.here ? 'Você está em' : 'Prédio escolhido', distanceLabel(building.distance_m)].filter(Boolean).join(' · ')}</Text>
                <Text style={styles.heroName} numberOfLines={2}>{building.name}</Text>
              </>
            ) : (
              <>
                <Text style={styles.heroName}>Escolha o prédio</Text>
                <Text style={styles.heroSmall}>
                  {buildings && buildings.length === 0
                    ? 'Nenhum prédio liberado para o seu acesso.'
                    : work.position
                      ? 'Nenhum prédio perto daqui. Toque para escolher na lista.'
                      : 'Sem a localização do celular. Toque para escolher na lista.'}
                </Text>
              </>
            )}
          </View>
          <View style={styles.swap}>
            <Text style={styles.swapText}>{building ? 'Trocar' : 'Escolher'}</Text>
          </View>
        </Pressable>

        {building && building.meters !== 0 && route && !work.routeError ? (
          <>
            <View style={styles.heroMid}>
              <Ring value={total > 0 ? done / total : 0} size={112} stroke={11} color={HERO.ring} track="rgba(255,255,255,0.12)">
                <Text style={styles.ringBig} accessibilityLabel={`${done} de ${total} relógios lidos`}>
                  {done}
                  <Text style={styles.ringOf}>/{total}</Text>
                </Text>
                <Text style={styles.ringLabel}>{total === 1 ? 'relógio lido' : 'relógios lidos'}</Text>
              </Ring>
              <View style={styles.kinds}>
                {KINDS.map((kind) => {
                  const p = progress(kind);
                  if (!p) return null;
                  const d = Math.min(p.total, p.done);
                  return (
                    <View key={kind} accessible accessibilityLabel={`${KIND_LABEL[kind]}: ${d} de ${p.total}`}>
                      <View style={styles.kindHead}>
                        <Ionicons name={kindTone[kind].icon} size={15} color={HERO.kind[kind]} />
                        <Text style={styles.kindName}>{KIND_LABEL[kind]}</Text>
                        <Text style={styles.kindCount}>
                          {d}/{p.total}
                        </Text>
                      </View>
                      <View style={styles.kindBar}>
                        <View style={[styles.kindFill, { width: `${p.total > 0 ? (d / p.total) * 100 : 0}%`, backgroundColor: HERO.kind[kind] }]} />
                      </View>
                    </View>
                  );
                })}
              </View>
            </View>
            {route.closed ? (
              <Text style={styles.heroNote}>O mês de {competenceLabel(competence).toLowerCase()} está fechado no ERP para este prédio. Peça para reabrir antes de lançar leituras.</Text>
            ) : missing > 0 ? (
              <>
                <Pressable onPress={() => router.push('/predios' as Href)} accessibilityRole="button" style={({ pressed }) => [styles.go, pressed && { opacity: 0.85 }]}>
                  <Ionicons name="play" size={17} color={colors.brand} />
                  <Text style={styles.goText}>{done > 0 ? 'Continuar leitura' : 'Começar leitura'}</Text>
                </Pressable>
                <Text style={styles.heroNote}>
                  Faltam {count(missingUnits, 'unidade', 'unidades')}, na ordem que você preferir
                </Text>
              </>
            ) : (
              <View style={styles.allDone}>
                <Ionicons name="checkmark-circle" size={20} color={HERO.ring} />
                <Text style={styles.allDoneText}>
                  {pending.length > 0 ? `Tudo lido. ${count(pending.length, 'leitura espera', 'leituras esperam')} envio.` : 'Tudo lido. As leituras do mês já estão no ERP.'}
                </Text>
              </View>
            )}
          </>
        ) : null}
      </View>

      {building && !building.has_point && work.position && route ? (
        <Card style={styles.hint}>
          <Body muted style={styles.hintText}>Este prédio ainda não tem localização. Se você está nele agora, guarde para o app achar sozinho da próxima vez.</Body>
          <Button title="Estou aqui: guardar a localização" variant="secondary" onPress={() => void markHere()} />
        </Card>
      ) : null}

      {building && building.meters === 0 ? (
        <Card style={styles.hint}>
          <Body muted style={styles.hintText}>
            Este prédio ainda não tem relógio cadastrado. Cadastre os relógios no ERP, em Operacional › Relógios, e puxe esta tela para atualizar.
          </Body>
        </Card>
      ) : building ? (
        work.routeError ? (
          <ErrorBox error={work.routeError} onRetry={() => void work.reloadRoute()} />
        ) : !route ? (
          <Loading />
        ) : null
      ) : null}

      {next ? (
        <Card style={styles.nextCard} onPress={() => router.push('/escolher' as Href)} accessibilityLabel={`Próximo prédio: ${next.name}`}>
          <View style={styles.nextIcon}>
            <Ionicons name="business" size={18} color={colors.brand} />
          </View>
          <View style={{ flex: 1 }}>
            <Text style={styles.nextTitle}>Próximo prédio</Text>
            <Text style={styles.small} numberOfLines={1}>
              {[next.name, distanceLabel(next.distance_m)].filter(Boolean).join(' · ')}
            </Text>
          </View>
          <Ionicons name="chevron-forward" size={18} color={colors.faint} />
        </Card>
      ) : null}
    </Screen>
  );
}

/** Cores do cartão verde-escuro do prédio (fundo do menu do ERP, com os tons de água e gás mais claros para o escuro). */
const HERO = {
  bg: colors.sidebar,
  accent: '#7fd6a4',
  ring: '#4cc98a',
  muted: '#9fc9b3',
  kind: { agua: '#5fb0f0', gas: '#f0a04b', energia: '#e3c45a' } as Record<Kind, string>,
};

const styles = StyleSheet.create({
  logo: { width: 34, height: 44, marginTop: 4 },
  hero: {
    backgroundColor: HERO.bg,
    borderRadius: 24,
    padding: space[4] + 2,
    gap: space[4],
    shadowColor: colors.sidebar,
    shadowOpacity: 0.25,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: 10 },
    elevation: 6,
  },
  heroTop: { flexDirection: 'row', alignItems: 'center', gap: space[3] },
  pin: { width: 38, height: 38, borderRadius: 12, backgroundColor: 'rgba(220,243,229,0.14)', alignItems: 'center', justifyContent: 'center' },
  heroSmall: { fontFamily: fonts.regular, fontSize: 12.5, color: HERO.muted },
  heroName: { fontFamily: fonts.bold, fontSize: 17, color: '#fff' },
  swap: { backgroundColor: 'rgba(127,214,164,0.13)', borderRadius: radius.pill, paddingHorizontal: 12, paddingVertical: 7 },
  swapText: { fontFamily: fonts.semibold, fontSize: 13, color: HERO.accent },
  heroMid: { flexDirection: 'row', alignItems: 'center', gap: space[5] },
  ringBig: { fontFamily: fonts.bold, fontSize: 28, color: '#fff', letterSpacing: -0.8 },
  ringOf: { fontFamily: fonts.medium, fontSize: 15, color: HERO.muted, letterSpacing: 0 },
  ringLabel: { fontFamily: fonts.regular, fontSize: 11, color: HERO.muted },
  kinds: { flex: 1, gap: space[4] },
  kindHead: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  kindName: { flex: 1, fontFamily: fonts.semibold, fontSize: 14, color: '#fff' },
  kindCount: { fontFamily: fonts.medium, fontSize: 13, color: '#cfe9db' },
  kindBar: { height: 7, borderRadius: 4, backgroundColor: 'rgba(255,255,255,0.14)', marginTop: 7, overflow: 'hidden' },
  kindFill: { height: '100%', borderRadius: 4 },
  go: { height: 54, borderRadius: 15, backgroundColor: '#fff', flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: space[2] },
  goText: { fontFamily: fonts.bold, fontSize: 16.5, color: colors.text },
  heroNote: { fontFamily: fonts.regular, fontSize: 12.5, color: HERO.muted, textAlign: 'center', marginTop: -space[2] },
  allDone: { flexDirection: 'row', alignItems: 'center', gap: space[2], backgroundColor: 'rgba(76,201,138,0.14)', borderRadius: 14, padding: space[3] },
  allDoneText: { flex: 1, fontFamily: fonts.semibold, fontSize: 14, color: '#fff' },
  small: { fontFamily: fonts.regular, fontSize: 13, color: colors.muted },
  hint: { gap: space[3], backgroundColor: colors.brandSoft, borderColor: colors.accentLine },
  hintText: { fontSize: 14, lineHeight: 20 },
  nextCard: { flexDirection: 'row', alignItems: 'center', gap: space[3] },
  nextIcon: { width: 38, height: 38, borderRadius: 12, backgroundColor: colors.brandSoft, alignItems: 'center', justifyContent: 'center' },
  nextTitle: { fontFamily: fonts.semibold, fontSize: 15, color: colors.text },
});
