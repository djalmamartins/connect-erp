import Ionicons from '@expo/vector-icons/Ionicons';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { ApiError } from '../../src/api/client';
import { useAuth, useGuard } from '../../src/auth/AuthContext';
import { date } from '../../src/lib/format';
import { shiftProgress, timeOf } from '../../src/lib/portaria';
import { usePortaria } from '../../src/lib/usePortaria';
import { colors, fonts, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Avatar, ListCard, ListRow, SectionLabel, UnitTile } from '../../src/ui/blocks';
import { Columns, Empty, ErrorBox, Loading, Screen, StatusBadge } from '../../src/ui/kit';

/** Data do recado: hoje só a hora; outro dia, "06/12 17:40". */
function when(value: string, today: string): string {
  const d = value.slice(0, 10);
  return d === today ? timeOf(value) : `${date(d).slice(0, 5)} ${timeOf(value)}`;
}

/**
 * Turno: o livro da portaria (o que o próximo porteiro precisa saber), as ocorrências e o "Passar o turno".
 * Visual de 07/12 (ADR 0795): cartão vinho do turno com a barra do tempo, livro em linha do tempo e anotar numa linha.
 */
export default function ShiftTab() {
  const { api, shift, device, endShift } = useAuth();
  const guard = useGuard();
  const logbook = usePortaria((a) => a.logbook());
  const occurrences = usePortaria((a) => a.occurrences());
  const [text, setText] = useState('');
  const [busy, setBusy] = useState(false);
  const progress = shift ? shiftProgress(shift.started_at, shift.expires_at) : null;
  const now = new Date();
  const todayIso = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;

  async function save() {
    if (text.trim().length < 3) return;
    setBusy(true);
    try {
      await guard(() => api.note(text.trim()));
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
    <Screen tab title="Turno" refreshing={logbook.refreshing} onRefresh={() => { void logbook.reload(); void occurrences.reload(); }}>
      {shift ? (
        <View style={styles.card}>
          <View style={styles.cardHead}>
            <Avatar name={shift.staff.name} color={colors.goldDeep} size={48} />
            <View style={{ flex: 1 }}>
              <Text style={styles.cardName}>{shift.staff.name}</Text>
              <Text style={styles.cardSub}>
                Desde {timeOf(shift.started_at)} · fecha sozinho às {timeOf(shift.expires_at)}
              </Text>
            </View>
          </View>
          <View style={styles.bar} accessibilityLabel={`${Math.round((progress?.ratio ?? 0) * 100)}% do turno`}>
            <View style={[styles.barFill, { width: `${Math.round((progress?.ratio ?? 0) * 100)}%` }]} />
          </View>
          <View style={styles.cardFoot}>
            <Text style={styles.cardSmall}>{progress?.elapsed ? `${progress.elapsed} de turno` : ''}</Text>
            <Text style={styles.cardSmall}>{device?.label}</Text>
          </View>
          <Pressable onPress={handOver} accessibilityRole="button" style={({ pressed }) => [styles.handover, pressed && { opacity: 0.75 }]}>
            <Ionicons name="swap-horizontal" size={19} color={colors.onBrand} />
            <Text style={styles.handoverText}>Passar o turno</Text>
          </Pressable>
        </View>
      ) : null}
      <Columns>
        <View style={{ gap: space[2] }}>
          <SectionLabel>Livro da portaria</SectionLabel>
          <View style={styles.compose}>
            <TextInput
              value={text}
              onChangeText={setText}
              placeholder="Anotar para o próximo turno…"
              placeholderTextColor={colors.faint}
              multiline
              maxLength={1000}
              accessibilityLabel="O que o próximo turno precisa saber"
              style={styles.composeInput}
            />
            <Pressable onPress={save} disabled={busy || text.trim().length < 3} accessibilityRole="button" accessibilityLabel="Anotar" style={[styles.send, (busy || text.trim().length < 3) && { opacity: 0.45 }]}>
              <Ionicons name="send" size={18} color={colors.onBrand} />
            </Pressable>
          </View>
          {logbook.loading ? <Loading /> : logbook.error ? <ErrorBox error={logbook.error} onRetry={logbook.reload} /> : !logbook.data?.length ? <Empty text="Nada anotado nos últimos 3 dias." /> : (
            <View style={{ paddingLeft: space[2], marginTop: space[2] }}>
              {logbook.data.map((l, i) => (
                <View key={l.id} style={styles.entry}>
                  <View style={styles.rail}>
                    <View style={[styles.railDot, i === 0 && { backgroundColor: colors.brand }]} />
                    {i < (logbook.data?.length ?? 0) - 1 ? <View style={styles.railLine} /> : null}
                  </View>
                  <View style={{ flex: 1, paddingBottom: space[4] }}>
                    <Text style={styles.entryMeta}>
                      {when(l.created_at, todayIso)} · {l.staff_name}
                    </Text>
                    <Text style={styles.entryBody}>{l.body}</Text>
                  </View>
                </View>
              ))}
            </View>
          )}
        </View>
        <View style={{ gap: space[2] }}>
          <SectionLabel count={occurrences.data?.length}>Ocorrências</SectionLabel>
          {occurrences.loading ? <Loading /> : occurrences.error ? <ErrorBox error={occurrences.error} onRetry={occurrences.reload} /> : (
            <ListCard>
              {!occurrences.data?.length ? (
                <ListRow left={<UnitTile icon="checkmark" tone="success" />} title="Nenhuma ocorrência recente" />
              ) : (
                occurrences.data.map((o) => (
                  <ListRow
                    key={o.id}
                    left={<UnitTile icon="alert-circle-outline" />}
                    title={o.subject}
                    subtitle={[date(o.occurred_on).slice(0, 5), o.unit, o.protocol].filter(Boolean).join(' · ')}
                    right={<StatusBadge kind="occurrence" status={o.status} />}
                  />
                ))
              )}
            </ListCard>
          )}
        </View>
      </Columns>
    </Screen>
  );
}

const styles = StyleSheet.create({
  card: { backgroundColor: colors.dark, borderRadius: 20, padding: space[4], gap: space[2] },
  cardHead: { flexDirection: 'row', alignItems: 'center', gap: space[3] },
  cardName: { fontFamily: fonts.bold, fontSize: 16.5, color: colors.onBrand },
  cardSub: { fontFamily: fonts.regular, fontSize: 13, color: colors.darkMuted, marginTop: 2 },
  bar: { height: 6, borderRadius: 3, backgroundColor: 'rgba(255,255,255,0.15)', marginTop: space[3], overflow: 'hidden' },
  barFill: { height: 6, borderRadius: 3, backgroundColor: colors.gold },
  cardFoot: { flexDirection: 'row', justifyContent: 'space-between' },
  cardSmall: { fontFamily: fonts.regular, fontSize: 12, color: colors.darkMuted },
  handover: { marginTop: space[3], height: 46, borderRadius: 13, borderWidth: 1.5, borderColor: 'rgba(255,255,255,0.35)', flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: space[2] },
  handoverText: { fontFamily: fonts.semibold, fontSize: 15.5, color: colors.onBrand },
  compose: { flexDirection: 'row', alignItems: 'flex-end', gap: space[2], backgroundColor: colors.surface, borderRadius: 16, borderWidth: StyleSheet.hairlineWidth, borderColor: colors.border, padding: 6, paddingLeft: space[4] },
  composeInput: { flex: 1, minHeight: 40, maxHeight: 120, fontFamily: fonts.regular, fontSize: 15, color: colors.text, paddingTop: 10, paddingBottom: 10 },
  send: { width: 40, height: 40, borderRadius: 12, backgroundColor: colors.brand, alignItems: 'center', justifyContent: 'center' },
  entry: { flexDirection: 'row', gap: space[3] },
  rail: { alignItems: 'center', width: 10 },
  railDot: { width: 10, height: 10, borderRadius: 5, backgroundColor: colors.accentLine, marginTop: 5 },
  railLine: { flex: 1, width: 2, backgroundColor: colors.border, marginTop: 2 },
  entryMeta: { fontFamily: fonts.semibold, fontSize: 12.5, color: colors.muted },
  entryBody: { fontFamily: fonts.regular, fontSize: 15, lineHeight: 21, color: colors.text, marginTop: 2 },
});
