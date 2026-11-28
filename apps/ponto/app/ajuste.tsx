import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { StyleSheet, Text } from 'react-native';
import { ApiError } from '../src/api/client';
import { useAuth } from '../src/auth/AuthContext';
import { parseDate, parseTime } from '../src/lib/format';
import { colors, fonts } from '../src/theme';
import { dialog } from '../src/ui/Dialog';
import { Body, Button, Card, Choice, Field, Screen } from '../src/ui/kit';

/**
 * Pedido de ajuste (ADR 0697): incluir a marcação que faltou ou desconsiderar uma errada. O gestor aprova no ERP e a
 * marcação original nunca é apagada. Desconsiderar abre a partir de uma marcação tocada no Mês (?punch=ID).
 */
export default function Ajuste() {
  const { api, refresh } = useAuth();
  const params = useLocalSearchParams<{ punch?: string; label?: string }>();
  const punchId = params.punch ? Number(params.punch) : null;
  const [kind, setKind] = useState<'include' | 'disregard'>(punchId ? 'disregard' : 'include');
  const [day, setDay] = useState('');
  const [time, setTime] = useState('');
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function submit() {
    setError(null);
    if (reason.trim().length < 5) {
      setError('Conte o motivo do ajuste.');
      return;
    }
    let body;
    if (kind === 'include') {
      const d = parseDate(day);
      const t = parseTime(time);
      if (!d || !t) {
        setError('Informe o dia (dd/mm/aaaa) e a hora (hh:mm) da marcação que faltou.');
        return;
      }
      body = { kind: 'include' as const, requested_at: `${d} ${t}:00`, reason: reason.trim() };
    } else {
      if (!punchId) {
        setError('Para desconsiderar, toque na marcação errada na aba Mês.');
        return;
      }
      body = { kind: 'disregard' as const, punch_id: punchId, reason: reason.trim() };
    }
    setBusy(true);
    try {
      await api.adjust(body);
      void refresh();
      await dialog.notice({ title: 'Pedido enviado', message: 'O gestor vai aprovar ou recusar no ERP. O pedido aparece no Mês como pendente.', tone: 'success' });
      router.back();
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Não foi possível enviar agora.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen title="Pedir ajuste" back="close">
      <Card>
        <Choice
          label="O que aconteceu?"
          value={kind}
          onChange={setKind}
          options={[
            { value: 'include', label: 'Esqueci de bater' },
            ...(punchId ? [{ value: 'disregard' as const, label: 'Bati errado' }] : []),
          ]}
        />
        {kind === 'include' ? (
          <>
            <Field label="Dia" value={day} onChangeText={setDay} mask="date" />
            <Field label="Hora" value={time} onChangeText={setTime} mask="time" />
          </>
        ) : (
          <Body muted>Desconsiderar: {params.label ?? `marcação ${punchId}`}</Body>
        )}
        <Field label="Motivo" value={reason} onChangeText={setReason} multiline maxLength={255} placeholder="Ex.: o celular estava sem bateria na saída" />
        {error ? <Text style={styles.error}>{error}</Text> : null}
        <Button title="Enviar pedido" onPress={submit} busy={busy} />
      </Card>
      <Body muted style={styles.note}>Só é possível pedir ajuste de até 2 meses atrás. A marcação original continua guardada.</Body>
    </Screen>
  );
}

const styles = StyleSheet.create({
  error: { fontFamily: fonts.medium, fontSize: 14, color: colors.danger },
  note: { fontSize: 13, lineHeight: 19 },
});
