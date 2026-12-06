import Ionicons from '@expo/vector-icons/Ionicons';
import { router, type Href } from 'expo-router';
import { StyleSheet, Text, View } from 'react-native';
import type { Kind } from '../../src/api/leituras';
import { useWork } from '../../src/lib/WorkContext';
import { competenceLabel, distanceLabel, groupByUnit, KIND_LABEL } from '../../src/lib/reading';
import { colors, fonts, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Body, Button, Card, ErrorBox, Loading, Screen } from '../../src/ui/kit';
import { OfflineBanner } from '../../src/ui/OfflineBanner';
import { KindProgress } from '../../src/ui/parts';

const KINDS: Kind[] = ['agua', 'gas', 'energia'];

/** Início: o prédio achado pela localização, o que falta no mês por tipo e o próximo relógio (ADR 0695). */
export default function Inicio() {
  const work = useWork();
  const { building, buildings, route, competence } = work;
  const pending = work.pendingFor(building?.id ?? null);

  // Sem sequência (ADR 0787): quanto falta e a pessoa escolhe a unidade na aba Prédio.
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

  return (
    <Screen
      title="Leituras"
      eyebrow={competenceLabel(competence)}
      tab
      refreshing={work.routeLoading}
      onRefresh={() => {
        void work.refreshBuildings();
      }}
    >
      <OfflineBanner staleAt={work.staleAt} waiting={work.waiting} noun={['leitura guardada', 'leituras guardadas']} />
      {work.buildingsError ? <ErrorBox error={work.buildingsError} onRetry={() => void work.refreshBuildings()} /> : null}

      <Card style={styles.where} onPress={() => router.push('/escolher' as Href)} accessibilityLabel="Trocar o prédio">
        <View style={styles.pin}>
          <Ionicons name={work.locating ? 'locate' : 'location'} size={22} color={colors.brand} />
        </View>
        <View style={{ flex: 1 }}>
          {work.locating && !building ? (
            <Body muted>Procurando o prédio mais perto…</Body>
          ) : building ? (
            <>
              <Text style={styles.small}>{building.here ? 'Você está em' : 'Prédio escolhido'}</Text>
              <Text style={styles.name}>{building.name}</Text>
              <Text style={styles.small}>{[building.address, distanceLabel(building.distance_m)].filter(Boolean).join(' · ')}</Text>
            </>
          ) : (
            <>
              <Text style={styles.name}>Escolha o prédio</Text>
              <Text style={styles.small}>
                {buildings && buildings.length === 0
                  ? 'Nenhum prédio liberado para o seu acesso.'
                  : work.position
                    ? 'Nenhum prédio perto daqui. Toque para escolher na lista.'
                    : 'Sem a localização do celular. Toque para escolher na lista.'}
              </Text>
            </>
          )}
        </View>
        <Text style={styles.link}>{building ? 'Trocar' : 'Escolher'}</Text>
      </Card>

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
        ) : (
          <>
            {route.closed ? (
              <Card style={styles.closed}>
                <Body>O mês de {competenceLabel(competence).toLowerCase()} está fechado no ERP para este prédio. Peça para reabrir antes de lançar leituras.</Body>
              </Card>
            ) : null}
            <Card>
              <Text style={styles.cardTitle}>Leituras deste mês</Text>
              {KINDS.map((kind) =>
                progress(kind) ? (
                  <KindProgress key={kind} kind={kind} progress={progress(kind)} />
                ) : (
                  <View key={kind} style={styles.none}>
                    <Text style={styles.small}>{KIND_LABEL[kind]}: não tem neste prédio</Text>
                  </View>
                ),
              )}
            </Card>
            {missing > 0 ? (
              <Card>
                <Text style={styles.small}>Falta ler</Text>
                <Text style={styles.next}>
                  {missing} relógio(s) em {missingUnits} unidade(s)
                </Text>
                <Text style={styles.small}>Escolha a unidade em que você está, na ordem que preferir.</Text>
              </Card>
            ) : (
              <Card>
                <Text style={styles.next}>Tudo lido neste prédio</Text>
                <Body muted>{pending.length > 0 ? `${pending.length} leitura(s) esperando envio na aba Enviar.` : 'As leituras do mês já estão no ERP.'}</Body>
              </Card>
            )}
            {missing > 0 && !route.closed ? <Button title="Escolher a unidade" onPress={() => router.push('/predios' as Href)} /> : null}
          </>
        )
      ) : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  where: { flexDirection: 'row', alignItems: 'center', gap: space[3] },
  pin: { width: 42, height: 42, borderRadius: 12, backgroundColor: colors.brandSoft, alignItems: 'center', justifyContent: 'center' },
  small: { fontFamily: fonts.regular, fontSize: 13, color: colors.muted },
  name: { fontFamily: fonts.bold, fontSize: 17, color: colors.text },
  link: { fontFamily: fonts.semibold, fontSize: 14, color: colors.brand },
  cardTitle: { fontFamily: fonts.bold, fontSize: 16, color: colors.text, marginBottom: space[1] },
  next: { fontFamily: fonts.bold, fontSize: 17, color: colors.text, marginVertical: 2 },
  none: { paddingVertical: space[2] },
  hint: { gap: space[3], backgroundColor: colors.brandSoft, borderColor: colors.accentLine },
  hintText: { fontSize: 14, lineHeight: 20 },
  closed: { backgroundColor: colors.warningSoft, borderColor: colors.warningSoft },
});
