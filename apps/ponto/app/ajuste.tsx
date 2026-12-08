import Ionicons from '@expo/vector-icons/Ionicons';
import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { ApiError } from '../src/api/client';
import type { Month } from '../src/api/ponto';
import { useAuth } from '../src/auth/AuthContext';
import { currentMonth, dmy, hm, kinds, shiftMonth } from '../src/lib/clock';
import { parseDate, parseTime, today } from '../src/lib/format';
import { applyMask } from '../src/lib/masks';
import { useResource } from '../src/lib/useResource';
import { adjustDays, adjustKind, dayParts, REASONS } from '../src/lib/visual';
import { colors, fonts, radius, space } from '../src/theme';
import { dialog } from '../src/ui/Dialog';
import { Button, Field, Screen } from '../src/ui/kit';

/**
 * Pedido de ajuste (ADR 0697; visual ADR 0798): incluir a marcação que faltou ou desconsiderar uma errada. Os últimos
 * dias em botões (com o que já foi batido), a hora grande e motivos prontos. O gestor aprova no ERP e a marcação
 * original nunca é apagada. Desconsiderar abre a partir de uma marcação tocada no Mês (?punch=ID); ?dia= já escolhe o dia.
 */
export default function Ajuste() {
  const { api, refresh } = useAuth();
  const params = useLocalSearchParams<{ punch?: string; label?: string; dia?: string }>();
  const punchId = params.punch ? Number(params.punch) : null;
  const [kind, setKind] = useState<'include' | 'disregard'>(punchId ? 'disregard' : 'include');
  const todayIso = today();
  const [day, setDay] = useState<string>(params.dia && /^\d{4}-\d{2}-\d{2}$/.test(params.dia) ? params.dia : todayIso);
  const [other, setOther] = useState('');
  const [useOther, setUseOther] = useState(false);
  const [time, setTime] = useState('');
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  // O mês de hoje e, no começo do mês, o anterior: os botões mostram o que já foi batido em cada dia.
  const month = currentMonth();
  const needPrev = new Date().getDate() < 6;
  const { data } = useResource(async () => {
    const months: Month[] = await Promise.all([api.month(month), ...(needPrev ? [api.month(shiftMonth(month, -1))] : [])]);
    return months.flatMap((m) => m.days);
  }, [month]);
  const days = adjustDays(data ?? [], todayIso);
  const chosen = useOther ? parseDate(other) : day;
  const chosenPunches = days.find((d) => d.date === chosen)?.punches ?? [];
  const t = parseTime(time);

  async function submit() {
    setError(null);
    if (reason.trim().length < 5) {
      setError('Conte o motivo do ajuste.');
      return;
    }
    let body;
    if (kind === 'include') {
      if (!chosen || !t) {
        setError('Escolha o dia e digite a hora (hh:mm) da marcação que faltou.');
        return;
      }
      body = { kind: 'include' as const, requested_at: `${chosen} ${t}:00`, reason: reason.trim() };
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
      await dialog.notice({ title: 'Pedido enviado', message: 'O gestor vai aprovar ou recusar no ERP. O pedido aparece no Mês como esperando.', tone: 'success' });
      router.back();
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Não foi possível enviar agora.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen title="Pedir ajuste" back="close">
      <Text style={styles.lead}>O gestor aprova no ERP. A marcação original fica guardada.</Text>

      <View style={styles.segment} accessibilityRole="radiogroup">
        {(
          [
            ['include', 'Esqueci de bater', 'add-circle-outline'],
            ['disregard', 'Bati errado', 'remove-circle-outline'],
          ] as const
        ).map(([value, label, icon]) => {
          const on = kind === value;
          const off = value === 'disregard' && !punchId;
          return (
            <Pressable
              key={value}
              onPress={() => (off ? dialog.toast('Para tirar uma marcação errada, toque nela na aba Mês.') : setKind(value))}
              accessibilityRole="radio"
              accessibilityState={{ selected: on }}
              accessibilityHint={off ? 'Volte ao Mês e toque na marcação errada' : undefined}
              style={[styles.segItem, on && styles.segOn]}
            >
              <Ionicons name={icon} size={17} color={on ? colors.brand : colors.muted} />
              <Text style={[styles.segText, on && { color: colors.text }]}>{label}</Text>
            </Pressable>
          );
        })}
      </View>

      {kind === 'include' ? (
        <>
          <Text style={styles.sec}>Qual dia</Text>
          <View style={styles.days}>
            {days.slice(0, 4).map((d) => {
              const on = !useOther && d.date === day;
              const { day: num, week } = dayParts(d.date);
              return (
                <Pressable
                  key={d.date}
                  onPress={() => {
                    setUseOther(false);
                    setDay(d.date);
                  }}
                  accessibilityRole="radio"
                  accessibilityState={{ selected: on }}
                  accessibilityLabel={`${week} ${dmy(d.date)}${d.incomplete ? ', sem saída' : ''}`}
                  style={[styles.dayBtn, on && styles.dayOn]}
                >
                  <Text style={[styles.dayWeek, on && { color: '#ffffff' }]}>{d.date === todayIso ? 'hoje' : week}</Text>
                  <Text style={[styles.dayNum, on && { color: '#ffffff' }]}>{num}</Text>
                  {d.incomplete && d.date !== todayIso ? <Text style={[styles.dayFlag, on && { color: '#ffd0c9' }]}>sem saída</Text> : null}
                </Pressable>
              );
            })}
            <Pressable onPress={() => setUseOther(true)} accessibilityRole="radio" accessibilityState={{ selected: useOther }} accessibilityLabel="Outro dia" style={[styles.dayOther, useOther && styles.dayOtherOn]}>
              <Ionicons name="calendar-outline" size={20} color={useOther ? colors.brand : colors.muted} />
            </Pressable>
          </View>
          {useOther ? <Field label="Outro dia" value={other} onChangeText={setOther} mask="date" /> : null}
          {chosen ? (
            <Text style={styles.small}>
              {chosenPunches.length === 0
                ? `${dmy(chosen)}: nenhuma marcação.`
                : `${dmy(chosen)}: ${kinds(chosenPunches)
                    .map((k, i) => `${k} ${hm(chosenPunches[i]!.punched_at)}`)
                    .join(' · ')}`}
            </Text>
          ) : null}

          <Text style={styles.sec}>Que horas foi</Text>
          <View style={styles.timeRow}>
            <TextInput
              value={time}
              onChangeText={(v) => setTime(applyMask('time', v))}
              keyboardType="number-pad"
              maxLength={5}
              placeholder="00:00"
              placeholderTextColor={colors.faint}
              accessibilityLabel="Hora da marcação que faltou"
              style={styles.time}
            />
            <Text style={styles.timeHint}>
              {t && chosen ? (
                <>
                  Vai como <Text style={styles.bold}>{adjustKind(chosenPunches, t)}</Text> de {dmy(chosen).slice(0, 5)}
                </>
              ) : (
                'Digite a hora em que você chegou ou saiu.'
              )}
            </Text>
          </View>
        </>
      ) : (
        <View style={styles.disregard}>
          <Ionicons name="remove-circle-outline" size={20} color={colors.danger} />
          <Text style={[styles.small, { flex: 1, color: colors.text }]}>Desconsiderar: {params.label ?? `marcação ${punchId}`}</Text>
        </View>
      )}

      <Text style={styles.sec}>Motivo</Text>
      <View style={styles.reasons}>
        {REASONS.map((r) => {
          const on = reason === r;
          return (
            <Pressable key={r} onPress={() => setReason(r)} accessibilityRole="button" accessibilityState={{ selected: on }} style={[styles.reason, on && styles.reasonOn]}>
              <Text style={[styles.reasonText, on && { color: colors.brand, fontFamily: fonts.semibold }]}>{r}</Text>
            </Pressable>
          );
        })}
      </View>
      <TextInput
        value={reason}
        onChangeText={setReason}
        multiline
        maxLength={255}
        placeholder="Ou conte com as suas palavras"
        placeholderTextColor={colors.faint}
        accessibilityLabel="Motivo"
        style={styles.reasonInput}
      />
      {error ? <Text style={styles.error}>{error}</Text> : null}
      <Button title="Enviar para o gestor" onPress={submit} busy={busy} />
      <Text style={styles.small}>Só é possível pedir ajuste de até 2 meses atrás.</Text>
    </Screen>
  );
}

const styles = StyleSheet.create({
  lead: { fontFamily: fonts.regular, fontSize: 13.5, color: colors.muted, marginTop: -space[2] },
  segment: { flexDirection: 'row', backgroundColor: '#ebe6f3', borderRadius: 14, padding: 4, gap: 3 },
  segItem: { flex: 1, height: 44, borderRadius: 11, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6 },
  segOn: { backgroundColor: colors.surface, shadowColor: '#000', shadowOpacity: 0.08, shadowRadius: 4, shadowOffset: { width: 0, height: 1 }, elevation: 1 },
  segText: { fontFamily: fonts.semibold, fontSize: 14.5, color: colors.muted },
  sec: { fontFamily: fonts.semibold, fontSize: 12, letterSpacing: 0.8, textTransform: 'uppercase', color: colors.faint, marginTop: space[2] },
  days: { flexDirection: 'row', gap: space[2] },
  dayBtn: { flex: 1, height: 70, borderRadius: 15, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, alignItems: 'center', justifyContent: 'center' },
  dayOn: { backgroundColor: colors.brand, borderColor: colors.brand },
  dayWeek: { fontFamily: fonts.regular, fontSize: 11.5, color: colors.muted },
  dayNum: { fontFamily: fonts.bold, fontSize: 21, color: colors.text },
  dayFlag: { fontFamily: fonts.semibold, fontSize: 10, color: colors.danger },
  dayOther: { width: 52, height: 70, borderRadius: 15, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, alignItems: 'center', justifyContent: 'center' },
  dayOtherOn: { borderColor: colors.brand, backgroundColor: colors.brandSoft },
  small: { fontFamily: fonts.regular, fontSize: 12.5, lineHeight: 18, color: colors.muted },
  timeRow: { flexDirection: 'row', alignItems: 'center', gap: space[3] },
  time: {
    width: 150,
    height: 58,
    borderRadius: 15,
    borderWidth: 1.5,
    borderColor: colors.brand,
    backgroundColor: colors.surface,
    textAlign: 'center',
    fontFamily: fonts.bold,
    fontSize: 28,
    letterSpacing: 1,
    color: colors.text,
  },
  timeHint: { flex: 1, fontFamily: fonts.regular, fontSize: 13, lineHeight: 18, color: colors.muted },
  bold: { fontFamily: fonts.bold, color: colors.text },
  disregard: { flexDirection: 'row', alignItems: 'center', gap: space[2], backgroundColor: colors.dangerSoft, borderRadius: 14, padding: space[3] },
  reasons: { flexDirection: 'row', flexWrap: 'wrap', gap: space[2] },
  reason: { height: 34, paddingHorizontal: 12, borderRadius: radius.pill, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.surface, justifyContent: 'center' },
  reasonOn: { borderColor: colors.brand, backgroundColor: colors.brandSoft },
  reasonText: { fontFamily: fonts.medium, fontSize: 13.5, color: colors.text },
  reasonInput: {
    minHeight: 62,
    borderRadius: 13,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surface,
    paddingHorizontal: 14,
    paddingTop: 12,
    paddingBottom: 12,
    fontFamily: fonts.regular,
    fontSize: 14.5,
    color: colors.text,
    textAlignVertical: 'top',
  },
  error: { fontFamily: fonts.medium, fontSize: 14, color: colors.danger },
});
