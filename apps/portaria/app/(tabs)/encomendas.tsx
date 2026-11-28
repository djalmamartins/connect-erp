import { router } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { ApiError } from '../../src/api/client';
import { useAuth, useGuard } from '../../src/auth/AuthContext';
import { date } from '../../src/lib/format';
import { carrierLabel, isStale, waitingText } from '../../src/lib/portaria';
import { usePortaria } from '../../src/lib/usePortaria';
import { colors, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { BigAction, Body, Button, Choice, Empty, ErrorBox, Field, IconRow, Loading, Screen } from '../../src/ui/kit';

/** Encomendas na portaria: quem ainda não retirou (as paradas há 5 dias ou mais em destaque) e o que entrou hoje. */
export default function Deliveries() {
  const { api } = useAuth();
  const guard = useGuard();
  const [filter, setFilter] = useState<'waiting' | 'today'>('waiting');
  const list = usePortaria((a) => a.deliveries(filter), [filter]);
  const [open, setOpen] = useState<number | null>(null);
  const [who, setWho] = useState('');
  const [busy, setBusy] = useState(false);

  async function pickUp(id: number) {
    setBusy(true);
    try {
      await guard(() => api.pickUp(id, who));
      dialog.toast('Retirada registrada');
      setOpen(null);
      setWho('');
      await list.reload();
    } catch (e) {
      await dialog.notice({ title: 'Não deu certo', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen tab title="Encomendas" refreshing={list.refreshing} onRefresh={list.reload}>
      <BigAction icon="cube" title="Chegou encomenda" subtitle="Registre para o morador retirar" onPress={() => router.push('/buscar?para=encomenda')} />
      <Choice
        label="Mostrar"
        value={filter}
        onChange={setFilter}
        options={[
          { value: 'waiting', label: 'Esperando retirada' },
          { value: 'today', label: 'Chegaram hoje' },
        ]}
      />
      {list.loading ? <Loading /> : list.error ? <ErrorBox error={list.error} onRetry={list.reload} /> : !list.data?.length ? (
        <Empty text={filter === 'waiting' ? 'Nenhuma encomenda esperando retirada.' : 'Nenhuma encomenda chegou hoje.'} />
      ) : (
        list.data.map((d) => {
          const stale = d.status === 'active' && isStale(d.waiting_days);
          const waiting = d.status === 'active';
          return (
            <IconRow
              key={d.id}
              icon="cube"
              tint={stale ? colors.warning : colors.brandStrong}
              bg={stale ? colors.warningSoft : colors.brandSoft}
              title={`${d.unit} · ${d.recipient}`}
              subtitle={`${carrierLabel(d.carrier)}${d.tracking_code ? ` · ${d.tracking_code}` : ''} · ${waiting ? waitingText(d.waiting_days) : `retirada por ${d.picked_up_by ?? '—'}`} · ${date(d.received_on)}${d.received_time ? ` ${d.received_time}` : ''}`}
              onPress={waiting ? () => { setOpen(open === d.id ? null : d.id); setWho(''); } : undefined}
              right={waiting ? undefined : <Body muted>Entregue</Body>}
            >
              {open === d.id ? (
                <View style={{ gap: space[3], marginTop: space[2] }}>
                  <Field label="Quem retirou" value={who} onChangeText={setWho} placeholder="Nome de quem está levando" autoCapitalize="words" />
                  <Button title="Registrar retirada" onPress={() => pickUp(d.id)} busy={busy} disabled={who.trim().length < 2} />
                </View>
              ) : null}
            </IconRow>
          );
        })
      )}
    </Screen>
  );
}
