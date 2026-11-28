import { router } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { ApiError } from '../../src/api/client';
import { useAuth, useGuard } from '../../src/auth/AuthContext';
import { kindLabel } from '../../src/lib/portaria';
import { usePortaria } from '../../src/lib/usePortaria';
import { colors } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { BigAction, Button, Columns, Empty, ErrorBox, IconRow, Loading, Screen, SectionTitle } from '../../src/ui/kit';

/** Quem está no prédio agora (com o botão de saída) e as visitas que os moradores avisaram para hoje. */
export default function Visits() {
  const { api } = useAuth();
  const guard = useGuard();
  const visits = usePortaria((a) => a.visits());
  const [leaving, setLeaving] = useState<number | null>(null);
  const v = visits.data;

  async function leave(id: number, name: string) {
    const ok = await dialog.confirm({ title: `Marcar a saída de ${name}?`, confirm: 'Marcar saída', tone: 'info', undo: false, undoText: 'A hora da saída fica registrada.' });
    if (!ok) return;
    setLeaving(id);
    try {
      const r = await guard(() => api.leave(id));
      dialog.toast(`Saída às ${r.left_time}`);
      await visits.reload();
    } catch (e) {
      await dialog.notice({ title: 'Não deu certo', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
    } finally {
      setLeaving(null);
    }
  }

  return (
    <Screen tab title="Visitas" subtitle={v ? `${v.today_total} entradas hoje` : undefined} refreshing={visits.refreshing} onRefresh={visits.reload}>
      <BigAction icon="person-add" title="Chegou visitante" subtitle="Procure a unidade e registre a entrada" onPress={() => router.push('/buscar?para=visita')} />
      {visits.loading ? <Loading /> : visits.error ? <ErrorBox error={visits.error} onRetry={visits.reload} /> : v ? (
        <Columns>
          <View style={{ gap: 12 }}>
            <SectionTitle>No prédio agora</SectionTitle>
            {v.inside.length === 0 ? <Empty text="Ninguém de fora no prédio agora." /> : v.inside.map((p) => (
              <IconRow
                key={p.id}
                icon="walk"
                title={p.name}
                subtitle={`${kindLabel(p.kind)}${p.unit ? ` · ${p.unit}` : ''} · entrou ${p.entered_time}${p.plate ? ` · ${p.plate}` : ''}`}
                right={<View style={{ width: 120 }}><Button title="Saiu" variant="secondary" onPress={() => leave(p.id, p.name)} busy={leaving === p.id} /></View>}
              />
            ))}
          </View>
          <View style={{ gap: 12 }}>
            <SectionTitle>Previstas para hoje</SectionTitle>
            {v.expected.length === 0 ? <Empty text="Nenhum morador avisou visita para hoje." /> : v.expected.map((e) => (
              <IconRow
                key={e.id}
                icon="calendar"
                tint={colors.success}
                bg={colors.successSoft}
                title={e.name}
                subtitle={`${e.unit}${e.notes ? ` · ${e.notes}` : ''}`}
                onPress={() => router.push(`/unidade/${e.unit_id}?para=visita&prevista=${e.id}`)}
              />
            ))}
          </View>
        </Columns>
      ) : null}
    </Screen>
  );
}
