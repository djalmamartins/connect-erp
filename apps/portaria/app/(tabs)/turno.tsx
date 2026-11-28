import { useState } from 'react';
import { View } from 'react-native';
import { ApiError } from '../../src/api/client';
import { useAuth, useGuard } from '../../src/auth/AuthContext';
import { date } from '../../src/lib/format';
import { timeOf } from '../../src/lib/portaria';
import { usePortaria } from '../../src/lib/usePortaria';
import { space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Body, Button, Card, CardTitle, Columns, Empty, ErrorBox, Field, Loading, Screen, SectionTitle, StatusBadge } from '../../src/ui/kit';

/** Turno: o livro da portaria (o que o próximo porteiro precisa saber), as ocorrências e o "Passar o turno". */
export default function ShiftTab() {
  const { api, shift, device, endShift } = useAuth();
  const guard = useGuard();
  const logbook = usePortaria((a) => a.logbook());
  const occurrences = usePortaria((a) => a.occurrences());
  const [text, setText] = useState('');
  const [busy, setBusy] = useState(false);

  async function save() {
    setBusy(true);
    try {
      await guard(() => api.note(text));
      setText('');
      dialog.toast('Anotado no livro');
      await logbook.reload();
    } catch (e) {
      await dialog.notice({ title: 'Não deu certo', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
    } finally {
      setBusy(false);
    }
  }

  async function handOver() {
    const ok = await dialog.confirm({
      title: 'Passar o turno?',
      message: 'O app volta para "Quem está no turno?" e o próximo porteiro entra com o PIN dele.',
      confirm: 'Passar o turno',
      tone: 'info',
    });
    if (ok) await endShift();
  }

  return (
    <Screen tab title="Turno" subtitle={shift ? `${shift.staff.name} · desde ${timeOf(shift.started_at)}` : undefined} refreshing={logbook.refreshing} onRefresh={() => { void logbook.reload(); void occurrences.reload(); }}>
      <Columns>
        <View style={{ gap: space[3] }}>
          <Card>
            <CardTitle>Anotar no livro</CardTitle>
            <Field label="O que o próximo turno precisa saber" value={text} onChangeText={setText} multiline maxLength={1000} placeholder="Ex.: chave do salão com o síndico; portão da garagem fechando devagar." />
            <Button title="Anotar" onPress={save} busy={busy} disabled={text.trim().length < 3} />
          </Card>
          <SectionTitle>Livro dos últimos 3 dias</SectionTitle>
          {logbook.loading ? <Loading /> : logbook.error ? <ErrorBox error={logbook.error} onRetry={logbook.reload} /> : !logbook.data?.length ? <Empty text="Nada anotado nos últimos 3 dias." /> : logbook.data.map((l) => (
            <Card key={l.id}>
              <Body muted>{date(l.created_at)} · {l.staff_name}</Body>
              <Body>{l.body}</Body>
            </Card>
          ))}
        </View>
        <View style={{ gap: space[3] }}>
          <SectionTitle>Ocorrências</SectionTitle>
          {occurrences.loading ? <Loading /> : occurrences.error ? <ErrorBox error={occurrences.error} onRetry={occurrences.reload} /> : !occurrences.data?.length ? <Empty text="Nenhuma ocorrência recente." /> : occurrences.data.map((o) => (
            <Card key={o.id}>
              <CardTitle>{o.subject}</CardTitle>
              <Body muted>{date(o.occurred_on)}{o.unit ? ` · ${o.unit}` : ''}{o.protocol ? ` · ${o.protocol}` : ''}</Body>
              <StatusBadge kind="occurrence" status={o.status} />
            </Card>
          ))}
          <Card>
            <CardTitle>Este aparelho</CardTitle>
            <Body muted>{device?.label}{device ? ` · ${device.condominium.name}` : ''}</Body>
            {shift ? <Body muted>O turno fecha sozinho às {timeOf(shift.expires_at)} de {date(shift.expires_at.slice(0, 10))}.</Body> : null}
            <Button title="Passar o turno" variant="danger" onPress={handOver} />
          </Card>
        </View>
      </Columns>
    </Screen>
  );
}
