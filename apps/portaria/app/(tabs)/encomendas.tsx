import { router } from 'expo-router';
import { useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { ApiError } from '../../src/api/client';
import type { Delivery } from '../../src/api/portaria';
import { useAuth, useGuard } from '../../src/auth/AuthContext';
import { date } from '../../src/lib/format';
import { carrierLabel, isStale, unitShort, waitingText } from '../../src/lib/portaria';
import { usePortaria } from '../../src/lib/usePortaria';
import { colors, fonts, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { FieldLabel, HeaderAction, ListCard, ListRow, MainButton, Pill, SectionLabel, Segmented, Sheet, SheetCancel, Tag, UnitTile } from '../../src/ui/blocks';
import { Empty, ErrorBox, Field, Loading, Screen } from '../../src/ui/kit';

/**
 * Encomendas na portaria: quem ainda não retirou (as paradas há 5 dias ou mais num grupo em destaque) e o que chegou hoje.
 * Visual de 07/12 (ADR 0795): contadores no segmento, número da unidade em quadrado e a retirada numa folha de baixo.
 */
export default function Deliveries() {
  const { api } = useAuth();
  const guard = useGuard();
  const [filter, setFilter] = useState<'waiting' | 'today'>('waiting');
  const waiting = usePortaria((a) => a.deliveries('waiting'));
  const today = usePortaria((a) => a.deliveries('today'));
  const list = filter === 'waiting' ? waiting : today;
  const [open, setOpen] = useState<Delivery | null>(null);
  const [who, setWho] = useState('');
  const [other, setOther] = useState(false);
  const [busy, setBusy] = useState(false);

  const reload = async () => {
    await Promise.all([waiting.reload(), today.reload()]);
  };

  function start(d: Delivery) {
    setOpen(d);
    setWho(d.recipient);
    setOther(false);
  }

  async function pickUp() {
    if (!open) return;
    setBusy(true);
    try {
      await guard(() => api.pickUp(open.id, who.trim()));
      setOpen(null);
      dialog.toast('Retirada registrada');
      await reload();
    } catch (e) {
      await dialog.notice({ title: 'Não deu certo', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
    } finally {
      setBusy(false);
    }
  }

  const row = (d: Delivery) => {
    const active = d.status === 'active';
    const stale = active && isStale(d.waiting_days);
    return (
      <ListRow
        key={d.id}
        left={<UnitTile text={unitShort(d.unit)} tone={stale ? 'warning' : 'brand'} />}
        title={d.recipient}
        subtitle={[carrierLabel(d.carrier), d.tracking_code].filter(Boolean).join(' · ')}
        onPress={active ? () => start(d) : undefined}
        accessibilityLabel={`${d.unit}, ${d.recipient}`}
        right={
          <View style={{ alignItems: 'flex-end' }}>
            <Text style={[styles.when, stale && { color: colors.warning, fontFamily: fonts.bold }]}>
              {active ? (d.waiting_days >= 2 ? `${d.waiting_days} dias` : d.waiting_days === 1 ? 'ontem' : `hoje ${d.received_time ?? ''}`.trim()) : 'Entregue'}
            </Text>
            <Text style={styles.whenSub}>{active ? 'Retirar ›' : d.picked_up_by ? `por ${d.picked_up_by}` : date(d.received_on)}</Text>
          </View>
        }
      />
    );
  };

  const data = list.data ?? [];
  const stale = filter === 'waiting' ? data.filter((d) => isStale(d.waiting_days)) : [];
  const rest = filter === 'waiting' ? data.filter((d) => !isStale(d.waiting_days)) : data;

  return (
    <Screen
      tab
      title="Encomendas"
      subtitle={waiting.data ? `${waiting.data.length} na portaria` : undefined}
      right={<HeaderAction label="Chegou" onPress={() => router.push('/buscar?para=encomenda')} />}
      refreshing={list.refreshing}
      onRefresh={reload}
    >
      <Segmented
        value={filter}
        onChange={setFilter}
        options={[
          { value: 'waiting', label: 'Esperando', count: waiting.data?.length },
          { value: 'today', label: 'Chegaram hoje', count: today.data?.length },
        ]}
      />
      {list.loading ? <Loading /> : list.error ? <ErrorBox error={list.error} onRetry={list.reload} /> : !data.length ? (
        <Empty text={filter === 'waiting' ? 'Nenhuma encomenda esperando retirada.' : 'Nenhuma encomenda chegou hoje.'} />
      ) : (
        <>
          {stale.length ? (
            <View style={{ gap: space[2] }}>
              <SectionLabel icon="warning" tone="warning">
                Há 5 dias ou mais
              </SectionLabel>
              <ListCard style={{ borderColor: '#f3dfb8' }}>{stale.map(row)}</ListCard>
            </View>
          ) : null}
          {rest.length ? (
            <View style={{ gap: space[2] }}>
              <SectionLabel>{filter === 'waiting' ? (stale.length ? 'Mais recentes' : 'Esperando retirada') : 'Hoje'}</SectionLabel>
              <ListCard>{rest.map(row)}</ListCard>
            </View>
          ) : null}
        </>
      )}
      <Sheet visible={!!open} onClose={() => setOpen(null)}>
        {open ? (
          <>
            <View style={styles.sheetHead}>
              <UnitTile text={unitShort(open.unit)} tone={isStale(open.waiting_days) ? 'warning' : 'brand'} size={56} />
              <View style={{ flex: 1 }}>
                <Text style={styles.sheetTitle}>Encomenda de {open.recipient}</Text>
                <Text style={styles.sheetSub}>{[carrierLabel(open.carrier), open.tracking_code].filter(Boolean).join(' · ')}</Text>
              </View>
            </View>
            <View style={{ alignSelf: 'flex-start' }}>
              <Tag
                icon="time"
                tone={isStale(open.waiting_days) ? 'warning' : 'neutral'}
                text={`Chegou ${date(open.received_on).slice(0, 5)}${open.received_time ? ` às ${open.received_time}` : ''} · ${waitingText(open.waiting_days)}`}
              />
            </View>
            <FieldLabel>Quem está levando?</FieldLabel>
            <View style={styles.wrapRow}>
              <Pill label={`${open.recipient} (destinatário)`} icon={!other ? 'checkmark' : undefined} variant={!other ? 'solid' : 'outline'} size="lg" onPress={() => { setOther(false); setWho(open.recipient); }} />
              <Pill label="Outra pessoa" icon="add" variant={other ? 'solid' : 'dashed'} size="lg" onPress={() => { setOther(true); setWho(''); }} />
            </View>
            {other ? <Field label="Nome de quem está levando" value={who} onChangeText={setWho} placeholder="Nome e, se for o caso, a unidade" autoCapitalize="words" autoFocus /> : null}
            <MainButton icon="checkmark-done" title="Registrar retirada" onPress={pickUp} busy={busy} disabled={who.trim().length < 2} />
            <SheetCancel onPress={() => setOpen(null)} />
          </>
        ) : null}
      </Sheet>
    </Screen>
  );
}

const styles = StyleSheet.create({
  when: { fontFamily: fonts.semibold, fontSize: 13.5, color: colors.text },
  whenSub: { fontFamily: fonts.regular, fontSize: 12, color: colors.faint, marginTop: 2 },
  sheetHead: { flexDirection: 'row', alignItems: 'center', gap: space[3] },
  sheetTitle: { fontFamily: fonts.bold, fontSize: 20, color: colors.text },
  sheetSub: { fontFamily: fonts.regular, fontSize: 13.5, color: colors.muted, marginTop: 2 },
  wrapRow: { flexDirection: 'row', flexWrap: 'wrap', gap: space[2] },
});
