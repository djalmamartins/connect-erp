import Ionicons from '@expo/vector-icons/Ionicons';
import { router, useLocalSearchParams } from 'expo-router';
import { useState, type ReactNode } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { ApiError } from '../../src/api/client';
import type { Carrier, EntryKind } from '../../src/api/portaria';
import { useAuth, useGuard } from '../../src/auth/AuthContext';
import { date } from '../../src/lib/format';
import { CARRIER_ICONS, CARRIERS, ENTRY_KINDS, firstName, formatPlate, initials, unitShort } from '../../src/lib/portaria';
import { usePortaria } from '../../src/lib/usePortaria';
import { colors, fonts, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { FieldLabel, ListCard, ListRow, MainButton, Pill, Segmented, Tag, UnitTile } from '../../src/ui/blocks';
import { ErrorBox, Field, Loading, Screen } from '../../src/ui/kit';

type Pick = { type: 'prevista'; id: number; name: string } | { type: 'autorizado'; id: number; name: string } | { type: 'outra' } | null;

/**
 * A unidade na portaria: primeiro nome de quem mora, visitas avisadas para hoje, autorizados e bloqueados
 * (documento mascarado), e o registro da entrada ou da encomenda. Nada de telefone, e-mail ou documento inteiro (LGPD).
 * Visual de 07/12 (ADR 0795): "Quem chegou?" em cartões de escolher, documento e placa recolhidos, botão fixo no pé;
 * na encomenda, os moradores em botões e a transportadora em quadrados.
 */
export default function UnitScreen() {
  const params = useLocalSearchParams<{ id: string; para?: string; prevista?: string }>();
  const unitId = Number(params.id);
  const mode = params.para === 'encomenda' ? 'encomenda' : 'visita';
  const { api } = useAuth();
  const guard = useGuard();
  const unit = usePortaria((a) => a.unit(unitId), [unitId]);
  const u = unit.data;

  const [pick, setPick] = useState<Pick>(null);
  const [kind, setKind] = useState<EntryKind>('visitante');
  const [name, setName] = useState('');
  const [doc, setDoc] = useState('');
  const [plate, setPlate] = useState('');
  const [notes, setNotes] = useState('');
  const [more, setMore] = useState(false);
  const [carrier, setCarrier] = useState<Carrier>('correios');
  const [tracking, setTracking] = useState('');
  const [busy, setBusy] = useState(false);
  const [prefilled, setPrefilled] = useState(false);
  const [typing, setTyping] = useState(false);

  // Veio de "Previstas para hoje": já escolhe a pessoa. Na encomenda, já escolhe o primeiro morador.
  if (u && !prefilled) {
    if (mode === 'visita' && params.prevista) {
      const f = u.expected.find((e) => e.id === Number(params.prevista));
      if (f) setPick({ type: 'prevista', id: f.id, name: f.name });
    }
    if (mode === 'encomenda' && u.residents[0]) setName(u.residents[0].first_name);
    setPrefilled(true);
  }

  const visitor = pick?.type === 'outra' ? name : pick ? pick.name : '';
  const forecast = pick?.type === 'prevista' ? pick.id : null;
  const canSubmit = mode === 'encomenda' ? name.trim().length >= 2 : visitor.trim().length >= 2;
  const residentNames = u?.residents.map((r) => r.first_name) ?? [];
  const otherName = mode === 'encomenda' && name !== '' && !residentNames.includes(name);

  async function submit() {
    setBusy(true);
    try {
      if (mode === 'encomenda') {
        const r = await guard(() => api.receive({ unit_id: unitId, recipient: name.trim(), carrier, tracking_code: tracking || null, notes: notes || null }));
        dialog.toast(`Encomenda registrada às ${r.received_time}`);
      } else {
        const r = await guard(() =>
          api.enter({ kind, person_name: visitor.trim(), unit_id: unitId, person_document: doc || null, plate: plate || null, notes: notes || null, visit_forecast_id: forecast }),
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

  const footer = u ? (
    mode === 'encomenda' ? (
      <MainButton icon="cube" title={name.trim() ? `Registrar encomenda para ${firstName(name)}` : 'Registrar encomenda'} onPress={submit} busy={busy} disabled={!canSubmit} />
    ) : (
      <MainButton
        icon="log-in-outline"
        title={visitor.trim() ? `Registrar entrada de ${visitor.trim().split(/\s+/).slice(0, 2).join(' ')}` : 'Escolha quem chegou'}
        onPress={submit}
        busy={busy}
        disabled={!canSubmit}
      />
    )
  ) : undefined;

  const header = u ? (
    <View style={styles.head}>
      <UnitTile text={unitShort(u.label)} tone="dark" size={60} />
      <View style={{ flex: 1 }}>
        <Text style={styles.headTitle}>{u.label}</Text>
        <Text style={styles.headSub}>
          {mode === 'encomenda' ? 'Registre e o morador fica sabendo' : u.residents.length ? `Mora: ${u.residents.map((r) => r.first_name).join(', ')}` : 'Nenhum morador cadastrado'}
        </Text>
      </View>
    </View>
  ) : null;

  const visitForm = u ? (
    <>
      {u.blocked.length ? (
        <View style={styles.blocked} accessibilityRole="alert">
          <Ionicons name="hand-left" size={22} color={colors.danger} />
          <View style={{ flex: 1 }}>
            {u.blocked.map((b) => (
              <View key={b.id}>
                <Text style={styles.blockedTitle}>Não deixar entrar: {b.name}</Text>
                {b.document || b.notes ? <Text style={styles.blockedSub}>{[b.document, b.notes].filter(Boolean).join(' · ')}</Text> : null}
              </View>
            ))}
          </View>
        </View>
      ) : null}
      <FieldLabel>Quem chegou?</FieldLabel>
      <ListCard>
        {u.expected.map((e) => {
          const on = pick?.type === 'prevista' && pick.id === e.id;
          return (
            <Choosable key={`p${e.id}`} on={on} onPress={() => { setPick({ type: 'prevista', id: e.id, name: e.name }); setKind('visitante'); }}
              initials={initials(e.name)} title={e.name}
              subtitle={[e.document ?? 'sem documento', e.authorized_by ? `avisou ${e.authorized_by}` : null, e.expected_until ? `até ${date(e.expected_until)}` : null].filter(Boolean).join(' · ')}
              tag={<Tag text="Prevista hoje" tone="success" />} />
          );
        })}
        {u.authorized.map((a) => {
          const on = pick?.type === 'autorizado' && pick.id === a.id;
          return (
            <Choosable key={`a${a.id}`} on={on} onPress={() => setPick({ type: 'autorizado', id: a.id, name: a.name })}
              initials={initials(a.name)} title={a.name}
              subtitle={[a.document ?? 'sem documento', a.notes].filter(Boolean).join(' · ')}
              tag={<Tag text={a.permanent ? 'Autorizada sempre' : a.valid_until ? `Até ${date(a.valid_until)}` : 'Autorizada'} />} />
          );
        })}
        <Choosable on={pick?.type === 'outra'} onPress={() => setPick({ type: 'outra' })} add title="Outra pessoa"
          subtitle={!u.expected.length && !u.authorized.length ? 'Ninguém avisado: interfone para a unidade antes de liberar.' : undefined} />
      </ListCard>
      {pick?.type === 'outra' ? <Field label="Nome" value={name} onChangeText={setName} placeholder="Nome de quem está entrando" autoCapitalize="words" autoFocus /> : null}
      <Segmented options={ENTRY_KINDS.map((k) => ({ value: k.value, label: k.label }))} value={kind} onChange={(k) => { setKind(k); if (k !== 'visitante' && pick?.type === 'prevista') setPick({ type: 'outra' }); }} />
      <Pressable onPress={() => setMore((m) => !m)} accessibilityRole="button" accessibilityState={{ expanded: more }} style={styles.more}>
        <Ionicons name="car-outline" size={19} color={colors.muted} />
        <Text style={styles.moreText}>Documento, placa e observação (opcional)</Text>
        <Ionicons name={more ? 'chevron-up' : 'chevron-down'} size={18} color={colors.muted} />
      </Pressable>
      {more ? (
        <View style={{ gap: space[3] }}>
          <Field label="Documento (opcional)" value={doc} onChangeText={setDoc} placeholder="RG ou CPF" autoCorrect={false} hint="Só se o condomínio pedir." />
          <Field label="Placa (opcional)" value={plate} onChangeText={(t) => setPlate(formatPlate(t))} autoCapitalize="characters" placeholder="ABC1D23" />
          <Field label="Observação (opcional)" value={notes} onChangeText={setNotes} />
        </View>
      ) : null}
    </>
  ) : null;

  const deliveryForm = u ? (
    <>
      <FieldLabel>Para quem?</FieldLabel>
      <View style={styles.wrapRow}>
        {residentNames.map((n) => (
          <Pill key={n} label={n} icon={name === n && !typing ? 'checkmark' : undefined} variant={name === n && !typing ? 'solid' : 'outline'} size="lg" onPress={() => { setName(n); setTyping(false); }} />
        ))}
        <Pill label="Outro nome" icon="add" variant={typing || otherName ? 'solid' : 'dashed'} size="lg" onPress={() => { setTyping(true); setName(''); }} />
      </View>
      {typing || otherName || residentNames.length === 0 ? <Field label="Nome na etiqueta" value={name} onChangeText={setName} placeholder="Nome na etiqueta" autoCapitalize="words" autoFocus={typing} /> : null}
      <FieldLabel>Transportadora</FieldLabel>
      <View style={styles.carriers}>
        {CARRIERS.map((c) => {
          const on = carrier === c.value;
          return (
            <Pressable key={c.value} onPress={() => setCarrier(c.value)} accessibilityRole="radio" accessibilityState={{ selected: on }} accessibilityLabel={c.label} style={[styles.carrier, on && styles.carrierOn]}>
              <Ionicons name={CARRIER_ICONS[c.value]} size={22} color={on ? colors.brandStrong : colors.text} />
              <Text style={[styles.carrierText, on && { color: colors.brandStrong }]} numberOfLines={2}>
                {c.label}
              </Text>
            </Pressable>
          );
        })}
      </View>
      <Field label="Código de rastreio (opcional)" value={tracking} onChangeText={setTracking} autoCapitalize="characters" autoCorrect={false} placeholder="Ex.: OV119284772BR" />
      <Field label="Observação (opcional)" value={notes} onChangeText={setNotes} placeholder="Ex.: caixa grande, geladeira" />
    </>
  ) : null;

  return (
    <Screen
      back
      right={<Tag icon={mode === 'encomenda' ? 'cube' : 'person-add'} text={mode === 'encomenda' ? 'Chegou encomenda' : 'Chegou visitante'} tone="brand" />}
      refreshing={unit.refreshing}
      onRefresh={unit.reload}
      footer={footer}
    >
      {unit.loading ? <Loading /> : unit.error ? <ErrorBox error={unit.error} onRetry={unit.reload} /> : u ? (
        <>
          {header}
          <View style={styles.form}>{mode === 'encomenda' ? deliveryForm : visitForm}</View>
        </>
      ) : null}
    </Screen>
  );
}

function Choosable({ on, onPress, initials: ini, title, subtitle, tag, add }: { on?: boolean; onPress: () => void; initials?: string; title: string; subtitle?: string; tag?: ReactNode; add?: boolean }) {
  return (
    <View style={on ? styles.chosen : undefined}>
      <ListRow
        onPress={onPress}
        accessibilityLabel={title}
        left={
          on ? (
            <View style={[styles.pickAvatar, { backgroundColor: colors.success }]}>
              <Ionicons name="checkmark" size={22} color="#fff" />
            </View>
          ) : add ? (
            <View style={[styles.pickAvatar, styles.pickAdd]}>
              <Ionicons name="add" size={22} color={colors.brandStrong} />
            </View>
          ) : (
            <View style={[styles.pickAvatar, { backgroundColor: colors.brandSoft }]}>
              <Text style={styles.pickInitials}>{ini}</Text>
            </View>
          )
        }
        title={title}
        subtitle={subtitle}
        right={tag ?? (add ? undefined : null)}
      />
    </View>
  );
}

const styles = StyleSheet.create({
  form: { gap: space[3], width: '100%', maxWidth: 680 },
  head: { flexDirection: 'row', alignItems: 'center', gap: space[3], marginTop: space[1] },
  headTitle: { fontFamily: fonts.bold, fontSize: 26, letterSpacing: -0.4, color: colors.text },
  headSub: { fontFamily: fonts.regular, fontSize: 14, color: colors.muted, marginTop: 2 },
  blocked: { flexDirection: 'row', gap: space[3], alignItems: 'center', backgroundColor: colors.dangerSoft, borderRadius: 14, padding: space[3] },
  blockedTitle: { fontFamily: fonts.bold, fontSize: 14.5, color: '#a3281c' },
  blockedSub: { fontFamily: fonts.regular, fontSize: 12.5, color: '#a3281c' },
  chosen: { borderWidth: 2, borderColor: colors.brand, borderRadius: 18, margin: -1 },
  pickAvatar: { width: 42, height: 42, borderRadius: 21, alignItems: 'center', justifyContent: 'center' },
  pickAdd: { borderWidth: 2, borderStyle: 'dashed', borderColor: colors.accentLine },
  pickInitials: { fontFamily: fonts.bold, fontSize: 15, color: colors.brandStrong },
  more: { flexDirection: 'row', alignItems: 'center', gap: space[2], minHeight: 50, borderRadius: 14, backgroundColor: colors.surface, borderWidth: StyleSheet.hairlineWidth, borderColor: colors.border, paddingHorizontal: space[4] },
  moreText: { flex: 1, fontFamily: fonts.medium, fontSize: 14.5, color: colors.muted },
  wrapRow: { flexDirection: 'row', flexWrap: 'wrap', gap: space[2] },
  carriers: { flexDirection: 'row', gap: space[2] },
  carrier: { flex: 1, minHeight: 78, borderRadius: 14, backgroundColor: colors.surface, borderWidth: StyleSheet.hairlineWidth, borderColor: colors.border, alignItems: 'center', justifyContent: 'center', gap: 6, padding: space[2] },
  carrierOn: { borderWidth: 2, borderColor: colors.brand, backgroundColor: colors.brandSoft },
  carrierText: { fontFamily: fonts.semibold, fontSize: 12.5, color: colors.text, textAlign: 'center' },
});
