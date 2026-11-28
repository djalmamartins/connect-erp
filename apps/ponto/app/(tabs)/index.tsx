import Ionicons from '@expo/vector-icons/Ionicons';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';
import { useAuth } from '../../src/auth/AuthContext';
import { hm, kinds, localHm, where, whereText, type Position, type Where } from '../../src/lib/clock';
import { longToday } from '../../src/lib/format';
import { currentPosition } from '../../src/lib/location';
import { usePunch } from '../../src/lib/PunchContext';
import { colors, fonts, radius, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Body, Button, Card, CardTitle, Screen } from '../../src/ui/kit';

const TONE: Record<Where['state'], { icon: 'checkmark-circle' | 'alert-circle' | 'close-circle' | 'cellular-outline'; tint: string; bg: string }> = {
  inside: { icon: 'checkmark-circle', tint: colors.success, bg: colors.successSoft },
  outside: { icon: 'close-circle', tint: colors.danger, bg: colors.dangerSoft },
  weak: { icon: 'cellular-outline', tint: colors.warning, bg: colors.warningSoft },
  mocked: { icon: 'close-circle', tint: colors.danger, bg: colors.dangerSoft },
  no_place: { icon: 'alert-circle', tint: colors.warning, bg: colors.warningSoft },
  no_gps: { icon: 'alert-circle', tint: colors.warning, bg: colors.warningSoft },
};

function useClock(): Date {
  const [now, setNow] = useState(new Date());
  useEffect(() => {
    const id = setInterval(() => setNow(new Date()), 1000);
    return () => clearInterval(id);
  }, []);
  return now;
}

/** Tela do ponto: hora, onde você está, o botão (Entrada ou Saída) e as marcações de hoje. */
export default function Ponto() {
  const { me, refresh } = useAuth();
  const { punch, busy, queue, sendWaiting } = usePunch();
  const now = useClock();
  const [pos, setPos] = useState<Position | null>(null);
  const [locating, setLocating] = useState(true);
  const [refreshing, setRefreshing] = useState(false);

  const locate = useCallback(async () => {
    setLocating(true);
    setPos(await currentPosition());
    setLocating(false);
  }, []);

  useFocusEffect(
    useCallback(() => {
      void locate();
    }, [locate]),
  );

  const status = me ? where(me.places, pos) : null;
  const next = me?.next ?? 'in';
  const label = next === 'in' ? 'Bater entrada' : 'Bater saída';
  const time = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
  const today = me?.today ?? [];
  const todayKinds = kinds(today);

  async function onPunch(qr?: string) {
    const result = await punch(qr);
    if (result.kind === 'done') {
      router.push({ pathname: '/comprovante', params: { data: JSON.stringify(result.receipt), novo: '1' } });
    } else if (result.kind === 'saved') {
      await dialog.notice({
        title: 'Guardado no celular',
        message: 'Sem internet agora. A marcação ficou guardada com a hora certa e vai sozinha quando a internet voltar.',
        tone: 'success',
        icon: 'cloud-offline',
      });
    } else if (result.kind === 'refused') {
      const tip = result.reason === 'accuracy' ? ' Se estiver dentro do prédio, use o QR code da portaria.' : '';
      await dialog.notice({ title: result.title, message: result.message + tip, tone: 'error' });
      void locate();
    }
  }

  return (
    <Screen
      title={me?.worker.name.split(' ')[0] ? `Olá, ${me.worker.name.split(' ')[0]}` : 'Ponto'}
      eyebrow={longToday(now)}
      subtitle={me ? `${me.worker.job} · ${me.worker.employer}` : undefined}
      tab
      refreshing={refreshing}
      onRefresh={async () => {
        setRefreshing(true);
        await Promise.all([refresh(), locate(), sendWaiting()]);
        setRefreshing(false);
      }}
    >
      <View style={styles.clockWrap}>
        <Text style={styles.clock} accessibilityLabel={`Agora são ${time}`}>
          {time}
        </Text>
        <Pressable
          onPress={() => void onPunch()}
          disabled={busy}
          accessibilityRole="button"
          accessibilityLabel={label}
          accessibilityState={{ busy }}
          style={({ pressed }) => [styles.punch, next === 'out' && styles.punchOut, pressed && { transform: [{ scale: 0.97 }] }, busy && { opacity: 0.7 }]}
        >
          {busy ? <ActivityIndicator color={colors.onBrand} size="large" /> : <Ionicons name="finger-print" size={64} color={colors.onBrand} />}
          <Text style={styles.punchText}>{busy ? 'Conferindo o local…' : label}</Text>
        </Pressable>
      </View>

      <Card>
        {locating && !pos ? (
          <View style={styles.whereRow}>
            <ActivityIndicator color={colors.brand} />
            <Body muted>Lendo a localização…</Body>
          </View>
        ) : status ? (
          <View style={styles.whereRow}>
            <View style={[styles.whereIcon, { backgroundColor: TONE[status.state].bg }]}>
              <Ionicons name={TONE[status.state].icon} size={22} color={TONE[status.state].tint} />
            </View>
            <View style={{ flex: 1 }}>
              <Text style={styles.whereText}>{whereText(status)}</Text>
              {pos?.accuracy != null ? <Body muted style={styles.small}>Precisão do GPS: {Math.round(pos.accuracy)} m</Body> : null}
            </View>
          </View>
        ) : (
          <Body muted>Sem internet: o local é conferido quando a marcação chegar ao servidor.</Body>
        )}
        <View style={styles.actions}>
          <Button title="Ler QR code da portaria" variant="secondary" onPress={() => router.push('/qr')} />
        </View>
      </Card>

      {queue.items.length > 0 ? (
        <Card>
          <CardTitle>Guardadas no celular</CardTitle>
          <Body muted>
            {queue.items.length} marcação(ões) feitas sem internet. Elas vão sozinhas quando a internet voltar.
            {queue.items.some((i) => i.error) ? ' Alguma foi recusada: veja o motivo e peça um ajuste no Mês.' : ''}
          </Body>
          {queue.items.map((i) => (
            <View key={i.input.client_id} style={styles.waitRow}>
              <Text style={styles.waitTime}>{localHm(i.input.device_time ?? i.savedAt)}</Text>
              <Text style={[styles.small, { flex: 1, color: i.error ? colors.danger : colors.muted }]}>{i.error ?? 'Esperando a internet'}</Text>
            </View>
          ))}
          <Button title="Enviar agora" variant="secondary" onPress={() => void sendWaiting()} />
        </Card>
      ) : null}

      <Card>
        <CardTitle>Hoje</CardTitle>
        {today.length === 0 ? (
          <Body muted>Nenhuma marcação hoje.</Body>
        ) : (
          today.map((p, i) => (
            <View key={p.id} style={styles.todayRow}>
              <Text style={styles.todayKind}>{todayKinds[i]}</Text>
              <Text style={styles.todayTime}>{hm(p.punched_at)}</Text>
              <Text style={styles.small}>
                NSR {p.nsr}
                {p.method === 'qr' ? ' · QR' : p.method === 'adjustment' ? ' · ajuste' : ''}
                {p.offline ? ' · sem internet' : ''}
              </Text>
            </View>
          ))
        )}
      </Card>
    </Screen>
  );
}

const styles = StyleSheet.create({
  clockWrap: { alignItems: 'center', gap: space[4], paddingVertical: space[2] },
  clock: { fontFamily: fonts.bold, fontSize: 56, color: colors.text, letterSpacing: 1, fontVariant: ['tabular-nums'] },
  punch: {
    width: 220,
    height: 220,
    borderRadius: 110,
    backgroundColor: colors.brand,
    alignItems: 'center',
    justifyContent: 'center',
    gap: space[2],
    borderWidth: 6,
    borderColor: colors.gold,
    shadowColor: colors.brandStrong,
    shadowOpacity: 0.25,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: 8 },
    elevation: 6,
  },
  punchOut: { backgroundColor: colors.brandStrong },
  punchText: { fontFamily: fonts.bold, fontSize: 18, color: colors.onBrand },
  whereRow: { flexDirection: 'row', alignItems: 'center', gap: space[3] },
  whereIcon: { width: 40, height: 40, borderRadius: radius.pill, alignItems: 'center', justifyContent: 'center' },
  whereText: { fontFamily: fonts.medium, fontSize: 15, lineHeight: 21, color: colors.text },
  actions: { marginTop: space[3] },
  small: { fontFamily: fonts.regular, fontSize: 13, color: colors.muted },
  waitRow: { flexDirection: 'row', alignItems: 'center', gap: space[3], paddingVertical: space[1] },
  waitTime: { fontFamily: fonts.semibold, fontSize: 15, color: colors.text, width: 52 },
  todayRow: { flexDirection: 'row', alignItems: 'center', gap: space[3], paddingVertical: space[2], borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.border },
  todayKind: { fontFamily: fonts.medium, fontSize: 15, color: colors.text, width: 72 },
  todayTime: { fontFamily: fonts.bold, fontSize: 17, color: colors.brandStrong, width: 60 },
});
