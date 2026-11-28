import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { ApiError } from '../../src/api/client';
import type { Carrier, EntryKind } from '../../src/api/portaria';
import { useAuth, useGuard } from '../../src/auth/AuthContext';
import { date } from '../../src/lib/format';
import { CARRIERS, ENTRY_KINDS, formatPlate } from '../../src/lib/portaria';
import { usePortaria } from '../../src/lib/usePortaria';
import { colors, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Body, Button, Card, CardTitle, Choice, Columns, ErrorBox, Field, IconRow, Loading, Screen } from '../../src/ui/kit';

/**
 * A unidade na portaria: primeiro nome de quem mora, visitas avisadas para hoje, autorizados e bloqueados
 * (documento mascarado), e o formulário da entrada ou da encomenda. Nada de telefone, e-mail ou documento inteiro (LGPD).
 */
export default function UnitScreen() {
  const params = useLocalSearchParams<{ id: string; para?: string; prevista?: string }>();
  const unitId = Number(params.id);
  const mode = params.para === 'encomenda' ? 'encomenda' : 'visita';
  const { api } = useAuth();
  const guard = useGuard();
  const unit = usePortaria((a) => a.unit(unitId), [unitId]);
  const u = unit.data;

  const [kind, setKind] = useState<EntryKind>('visitante');
  const [name, setName] = useState('');
  const [doc, setDoc] = useState('');
  const [plate, setPlate] = useState('');
  const [notes, setNotes] = useState('');
  const [forecast, setForecast] = useState<number | null>(params.prevista ? Number(params.prevista) : null);
  const [carrier, setCarrier] = useState<Carrier>('correios');
  const [tracking, setTracking] = useState('');
  const [busy, setBusy] = useState(false);
  const [prefilled, setPrefilled] = useState(false);

  if (u && forecast && !prefilled) {
    const f = u.expected.find((e) => e.id === forecast);
    if (f) setName(f.name);
    setPrefilled(true);
  }

  async function submit() {
    setBusy(true);
    try {
      if (mode === 'encomenda') {
        const r = await guard(() => api.receive({ unit_id: unitId, recipient: name, carrier, tracking_code: tracking || null, notes: notes || null }));
        dialog.toast(`Encomenda registrada às ${r.received_time}`);
      } else {
        const r = await guard(() =>
          api.enter({ kind, person_name: name, unit_id: unitId, person_document: doc || null, plate: plate || null, notes: notes || null, visit_forecast_id: forecast }),
        );
        dialog.toast(`Entrada registrada às ${r.entered_time}`);
      }
      router.back();
    } catch (e) {
      await dialog.notice({ title: 'Não deu certo', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
    } finally {
      setBusy(false);
    }
  }

  function pickExpected(id: number, visitor: string) {
    setForecast(id);
    setName(visitor);
    setKind('visitante');
  }

  function pickAuthorized(visitor: string) {
    setForecast(null);
    setName(visitor);
  }

  return (
    <Screen back title={u?.label ?? 'Unidade'} subtitle={mode === 'encomenda' ? 'Chegou encomenda' : 'Chegou visitante'} refreshing={unit.refreshing} onRefresh={unit.reload}>
      {unit.loading ? <Loading /> : unit.error ? <ErrorBox error={unit.error} onRetry={unit.reload} /> : u ? (
        <Columns>
          <View style={{ gap: space[3] }}>
            <Card>
              <CardTitle>Quem mora</CardTitle>
              <Body muted>{u.residents.length ? u.residents.map((r) => r.first_name).join(', ') : 'Nenhum morador cadastrado.'}</Body>
            </Card>
            {u.blocked.length ? (
              <Card style={{ backgroundColor: colors.dangerSoft, borderColor: colors.dangerSoft }}>
                <CardTitle>Não deixar entrar</CardTitle>
                {u.blocked.map((b) => (
                  <Body key={b.id} style={{ color: colors.danger }}>
                    {b.name}{b.document ? ` · ${b.document}` : ''}{b.notes ? ` · ${b.notes}` : ''}
                  </Body>
                ))}
              </Card>
            ) : null}
            {mode === 'visita' ? (
              <>
                {u.expected.map((e) => (
                  <IconRow
                    key={e.id}
                    icon={forecast === e.id ? 'checkmark-circle' : 'calendar'}
                    tint={colors.success}
                    bg={colors.successSoft}
                    title={`Previsto hoje: ${e.name}`}
                    subtitle={`${e.document ?? 'sem documento'}${e.authorized_by ? ` · avisou ${e.authorized_by}` : ''}${e.expected_until ? ` · até ${date(e.expected_until)}` : ''}`}
                    onPress={() => pickExpected(e.id, e.name)}
                  />
                ))}
                {u.authorized.map((a) => (
                  <IconRow
                    key={a.id}
                    icon="shield-checkmark"
                    title={`Autorizado: ${a.name}`}
                    subtitle={`${a.document ?? 'sem documento'}${a.permanent ? ' · permanente' : a.valid_until ? ` · até ${date(a.valid_until)}` : ''}`}
                    onPress={() => pickAuthorized(a.name)}
                  />
                ))}
                {!u.expected.length && !u.authorized.length ? (
                  <Body muted>Ninguém avisado nem autorizado. Interfone para a unidade antes de liberar.</Body>
                ) : null}
              </>
            ) : null}
          </View>
          <Card>
            {mode === 'encomenda' ? (
              <>
                <Field label="Para quem" value={name} onChangeText={setName} placeholder="Nome na etiqueta" autoCapitalize="words" />
                <Choice label="Transportadora" value={carrier} onChange={setCarrier} options={CARRIERS} />
                <Field label="Código de rastreio (opcional)" value={tracking} onChangeText={setTracking} autoCapitalize="characters" autoCorrect={false} />
                <Field label="Observação (opcional)" value={notes} onChangeText={setNotes} placeholder="Ex.: caixa grande, geladeira" />
                <Button title="Registrar encomenda" onPress={submit} busy={busy} disabled={name.trim().length < 2} />
              </>
            ) : (
              <>
                <Choice label="Quem é" value={kind} onChange={(k) => { setKind(k); if (k !== 'visitante') setForecast(null); }} options={ENTRY_KINDS} />
                <Field label="Nome" value={name} onChangeText={(t) => { setName(t); }} placeholder="Nome de quem está entrando" autoCapitalize="words" />
                <Field label="Documento (opcional)" value={doc} onChangeText={setDoc} placeholder="RG ou CPF" autoCorrect={false} hint="Só se o condomínio pedir." />
                <Field label="Placa (opcional)" value={plate} onChangeText={(t) => setPlate(formatPlate(t))} autoCapitalize="characters" placeholder="ABC1D23" />
                <Field label="Observação (opcional)" value={notes} onChangeText={setNotes} />
                <Button title={forecast ? 'Registrar entrada prevista' : 'Registrar entrada'} onPress={submit} busy={busy} disabled={name.trim().length < 2} />
              </>
            )}
          </Card>
        </Columns>
      ) : null}
    </Screen>
  );
}
