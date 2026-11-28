import { router } from 'expo-router';
import { View } from 'react-native';
import { useAuth } from '../../src/auth/AuthContext';
import { date } from '../../src/lib/format';
import { carrierLabel, firstName, greeting, isStale, timeOf, waitingText } from '../../src/lib/portaria';
import { usePortaria } from '../../src/lib/usePortaria';
import { colors, space } from '../../src/theme';
import { BigAction, Body, Card, CardTitle, Columns, Empty, ErrorBox, IconRow, Loading, Screen, Stat } from '../../src/ui/kit';

/** Início do turno: as duas ações do dia a dia em botões grandes, os números de hoje, encomendas paradas e o livro. */
export default function Home() {
  const { shift, device } = useAuth();
  const summary = usePortaria((api) => api.summary());
  const s = summary.data;
  const place = device ? `${device.condominium.name}${device.gatehouse ? ` · ${device.gatehouse.name}` : ''}` : '';

  return (
    <Screen
      tab
      eyebrow={place}
      title={`${greeting()}, ${firstName(shift?.staff.name ?? '')}`}
      refreshing={summary.refreshing}
      onRefresh={summary.reload}
    >
      <Columns>
        <BigAction icon="person-add" title="Chegou visitante" subtitle="Procure a unidade e registre a entrada" onPress={() => router.push('/buscar?para=visita')} />
        <BigAction icon="cube" title="Chegou encomenda" subtitle="Registre para o morador retirar" onPress={() => router.push('/buscar?para=encomenda')} />
      </Columns>
      <Columns>
        <BigAction tone="light" icon="alert-circle" title="Registrar ocorrência" subtitle="Vira chamado para a administração" onPress={() => router.push('/ocorrencia')} />
        <BigAction tone="light" icon="search" title="Achados e perdidos" onPress={() => router.push('/achados')} />
      </Columns>
      {summary.loading ? <Loading /> : summary.error ? <ErrorBox error={summary.error} onRetry={summary.reload} /> : s ? (
        <>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: space[3] }}>
            <Stat value={s.expected_visits} label="visitas previstas hoje" onPress={() => router.push('/visitas')} />
            <Stat value={s.inside_now} label="visitantes no prédio" onPress={() => router.push('/visitas')} />
            <Stat value={s.deliveries_waiting} label="encomendas na portaria" onPress={() => router.push('/encomendas')} />
            <Stat value={s.open_occurrences} label="ocorrências abertas" />
          </View>
          <Columns>
            <Card>
              <CardTitle>Encomendas esperando há mais tempo</CardTitle>
              {s.oldest_deliveries.length === 0 ? (
                <Body muted>Nenhuma encomenda na portaria.</Body>
              ) : (
                s.oldest_deliveries.map((d) => (
                  <Body key={d.id} style={isStale(d.waiting_days) ? { color: colors.warning } : undefined}>
                    {d.unit} · {d.recipient} · {carrierLabel(d.carrier)} · {waitingText(d.waiting_days)}
                  </Body>
                ))
              )}
            </Card>
            <Card>
              <CardTitle>Reservas de hoje</CardTitle>
              {s.reservations.length === 0 ? (
                <Body muted>Nenhuma reserva hoje ({date(s.today)}).</Body>
              ) : (
                s.reservations.map((r) => (
                  <Body key={r.id}>
                    {r.area} · {r.unit}
                    {r.starts ? ` · ${r.starts}${r.ends ? `–${r.ends}` : ''}` : ''}
                    {r.confirmed ? '' : ' (a confirmar)'}
                  </Body>
                ))
              )}
            </Card>
          </Columns>
          <IconRow icon="book" title="Livro da portaria" subtitle={s.logbook[0] ? `${timeOf(s.logbook[0].created_at)} · ${s.logbook[0].staff_name}: ${s.logbook[0].body}` : 'Nada anotado nos últimos 3 dias'} onPress={() => router.push('/turno')} />
        </>
      ) : (
        <Empty text="Nada por aqui ainda." />
      )}
    </Screen>
  );
}
