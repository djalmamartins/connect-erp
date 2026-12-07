import Ionicons from '@expo/vector-icons/Ionicons';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useEffect, useState, type ComponentProps } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';
import { useAuth } from '../../src/auth/AuthContext';
import { meters, where, whereText, type Position, type Where } from '../../src/lib/clock';
import { greeting, initials, longToday, today as todayIso } from '../../src/lib/format';
import { currentPosition } from '../../src/lib/location';
import { usePunch } from '../../src/lib/PunchContext';
import { pending } from '../../src/lib/queue';
import { duration, timeline, workedToday } from '../../src/lib/visual';
import { colors, fonts, radius, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Screen } from '../../src/ui/kit';

type IconName = ComponentProps<typeof Ionicons>['name'];

/** Selo do local no cartão roxo: cor e texto de cada situação. */
const CHIP: Record<Where['state'], { icon: IconName; fg: string; bg: string }> = {
  inside: { icon: 'checkmark-circle', fg: '#7fe0ab', bg: 'rgba(76,201,138,0.16)' },
  outside: { icon: 'close-circle', fg: '#ff9d90', bg: 'rgba(240,110,95,0.18)' },
  mocked: { icon: 'close-circle', fg: '#ff9d90', bg: 'rgba(240,110,95,0.18)' },
  weak: { icon: 'cellular-outline', fg: '#f6d98a', bg: 'rgba(236,210,122,0.16)' },
  no_place: { icon: 'alert-circle', fg: '#f6d98a', bg: 'rgba(236,210,122,0.16)' },
  no_gps: { icon: 'alert-circle', fg: '#f6d98a', bg: 'rgba(236,210,122,0.16)' },
};

function chipText(w: Where): string {
  switch (w.state) {
    case 'inside':
      return `No ${w.place.name}`;
    case 'outside':
      return 'Fora do local de trabalho';
    case 'mocked':
      return 'Local falso no celular';
    case 'weak':
      return 'GPS fraco aqui';
    case 'no_place':
      return 'Local sem ponto no mapa';
    case 'no_gps':
      return 'Sem localização';
  }
}

function useClock(): Date {
  const [now, setNow] = useState(new Date());
  useEffect(() => {
    const id = setInterval(() => setNow(new Date()), 1000);
    return () => clearInterval(id);
  }, []);
  return now;
}

const two = (n: number) => String(n).padStart(2, '0');

/** Tela do ponto (ADR 0794): cartão roxo com o local, a hora e o botão; embaixo, o dia em linha do tempo. */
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
  const good = status?.state === 'inside';
  const firstName = me?.worker.name.split(' ')[0] ?? '';
  const waiting = pending(queue);
  const todayKey = todayIso(now);
  const waitingToday = queue.items.filter((i) => todayIso(new Date(i.input.device_time ?? i.savedAt)) === todayKey);
  const items = timeline(me?.today ?? [], waitingToday);
  const worked = workedToday(
    items.filter((i) => i.state === 'done' || i.state === 'waiting').map((i) => `T${i.time}`),
    now.getHours() * 60 + now.getMinutes(),
  );

  async function onPunch() {
    const kind = next === 'in' ? 'Entrada' : 'Saída';
    const result = await punch();
    if (result.kind === 'done') {
      router.push({ pathname: '/comprovante', params: { data: JSON.stringify(result.receipt), novo: '1', tipo: kind } });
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

  const hint = busy
    ? 'Conferindo o local…'
    : !status
      ? 'Sem internet: o local é conferido quando a marcação chegar.'
      : status.state === 'inside'
        ? 'Toque e confirme com o Face ID ou a digital'
        : status.state === 'outside'
          ? `Você está a ${meters(status.distance)} do ${status.place.name}`
          : status.state === 'weak'
            ? 'Dentro do prédio? Use o QR da portaria'
            : 'Veja o aviso abaixo';
  const chip = locating && !pos ? null : status;
  // À direita do selo: a distância do prédio; sem ela, a precisão do GPS.
  const right =
    status && (status.state === 'inside' || status.state === 'outside')
      ? `a ${meters(status.distance)}`
      : pos?.accuracy != null
        ? `GPS ${Math.round(pos.accuracy)} m`
        : '';

  return (
    <Screen
      title={firstName ? `${greeting(now)}, ${firstName}` : 'Ponto'}
      eyebrow={longToday(now)}
      subtitle={me ? `${me.worker.job} · ${me.worker.employer}` : undefined}
      right={
        me ? (
          <View style={styles.avatar} accessibilityLabel={me.worker.name}>
            <Text style={styles.avatarText}>{initials(me.worker.name)}</Text>
          </View>
        ) : undefined
      }
      tab
      refreshing={refreshing}
      onRefresh={async () => {
        setRefreshing(true);
        await Promise.all([refresh(), locate(), sendWaiting()]);
        setRefreshing(false);
      }}
    >
      <View style={styles.hero}>
        <View style={styles.heroTop}>
          {chip ? (
            <View style={[styles.chip, { backgroundColor: CHIP[chip.state].bg }]}>
              <Ionicons name={CHIP[chip.state].icon} size={15} color={CHIP[chip.state].fg} />
              <Text style={[styles.chipText, { color: CHIP[chip.state].fg }]} numberOfLines={1}>
                {chipText(chip)}
              </Text>
            </View>
          ) : (
            <View style={[styles.chip, { backgroundColor: 'rgba(255,255,255,0.1)' }]}>
              <ActivityIndicator size="small" color="#c9bde8" />
              <Text style={[styles.chipText, { color: '#c9bde8' }]}>Lendo a localização…</Text>
            </View>
          )}
          <Text style={styles.heroRight} numberOfLines={1}>
            {right}
          </Text>
        </View>

        {waiting.length > 0 ? (
          <Pressable onPress={() => void sendWaiting()} accessibilityRole="button" accessibilityLabel="Enviar as marcações guardadas" style={styles.banner}>
            <View style={styles.bannerIcon}>
              <Ionicons name="cloud-offline" size={17} color="#8cc6f5" />
            </View>
            <View style={{ flex: 1 }}>
              <Text style={styles.bannerTitle}>{waiting.length === 1 ? '1 marcação guardada no celular' : `${waiting.length} marcações guardadas no celular`}</Text>
              <Text style={styles.bannerSub}>Vão sozinhas quando a internet voltar</Text>
            </View>
            <Text style={styles.bannerAction}>Enviar</Text>
          </Pressable>
        ) : null}

        <Text style={styles.clock} accessibilityLabel={`Agora são ${two(now.getHours())}:${two(now.getMinutes())}`}>
          {two(now.getHours())}:{two(now.getMinutes())}
          <Text style={styles.seconds}>:{two(now.getSeconds())}</Text>
        </Text>

        <View style={styles.ring}>
          <Pressable
            onPress={() => void onPunch()}
            disabled={busy}
            accessibilityRole="button"
            accessibilityLabel={label}
            accessibilityHint={hint}
            accessibilityState={{ busy }}
            style={({ pressed }) => [styles.punch, !good && styles.punchOff, pressed && { transform: [{ scale: 0.97 }] }, busy && { opacity: 0.75 }]}
          >
            {busy ? <ActivityIndicator color={colors.onBrand} size="large" /> : <Ionicons name="finger-print" size={58} color={colors.onBrand} />}
            <Text style={styles.punchText}>{label}</Text>
          </Pressable>
        </View>
        <Text style={styles.hint}>{hint}</Text>
      </View>

      {status && !good && status.state !== 'no_place' ? (
        <View style={styles.warn}>
          <View style={styles.warnIcon}>
            <Ionicons name={status.state === 'outside' ? 'navigate' : 'alert-circle'} size={19} color={colors.danger} />
          </View>
          <View style={{ flex: 1, gap: 2 }}>
            <Text style={styles.warnTitle}>{status.state === 'outside' ? 'O ponto só vale no local de trabalho' : chipText(status)}</Text>
            <Text style={styles.warnText}>
              {status.state === 'outside' ? `Chegue a até ${status.place.radius_m} m do ${status.place.name}. Já está lá dentro e o GPS errou? Use o QR da portaria.` : whereText(status)}
            </Text>
            <View style={styles.warnActions}>
              <Pressable onPress={() => void locate()} accessibilityRole="button" style={styles.smallBtn}>
                <Ionicons name="refresh" size={14} color={colors.brand} />
                <Text style={styles.smallBtnText}>Ler de novo</Text>
              </Pressable>
              <Pressable onPress={() => router.push('/qr')} accessibilityRole="button" style={styles.smallBtn}>
                <Ionicons name="qr-code-outline" size={14} color={colors.brand} />
                <Text style={styles.smallBtnText}>QR da portaria</Text>
              </Pressable>
            </View>
          </View>
        </View>
      ) : status?.state === 'no_place' ? (
        <View style={styles.warn}>
          <View style={[styles.warnIcon, { backgroundColor: colors.warningSoft }]}>
            <Ionicons name="map-outline" size={19} color={colors.warning} />
          </View>
          <Text style={[styles.warnText, { flex: 1 }]}>{whereText(status)}</Text>
        </View>
      ) : null}

      <View style={styles.card}>
        <View style={styles.cardHead}>
          <Text style={styles.cardTitle}>Hoje</Text>
          <Text style={styles.worked}>
            trabalhado <Text style={styles.workedValue}>{duration(worked)}</Text>
          </Text>
        </View>
        {items.map((i, n) => {
          const done = i.state !== 'next';
          const tint = i.state === 'waiting' ? colors.info : i.state === 'refused' ? colors.danger : done ? colors.brand : colors.faint;
          const bg = i.state === 'waiting' ? colors.infoSoft : i.state === 'refused' ? colors.dangerSoft : done ? colors.brandSoft : colors.surface;
          const icon: IconName = i.state === 'waiting' ? 'cloud-offline' : i.state === 'refused' ? 'alert' : i.kind === 'Entrada' ? 'log-in-outline' : 'log-out-outline';
          return (
            <View key={i.key} style={styles.tlRow} accessibilityLabel={`${i.kind} ${i.time === '—' ? 'ainda não batida' : `às ${i.time}`}. ${i.sub}`}>
              {n < items.length - 1 ? <View style={[styles.tlLine, { backgroundColor: done ? colors.brandSoft : colors.border }]} /> : null}
              <View style={[styles.tlDot, { backgroundColor: bg }, !done && styles.tlDotNext]}>
                <Ionicons name={icon} size={15} color={tint} />
              </View>
              <View style={{ flex: 1 }}>
                <Text style={[styles.tlKind, !done && { color: colors.faint }]}>{i.kind}</Text>
                <Text style={[styles.tlSub, (i.state === 'waiting' || i.state === 'refused') && { color: tint }]}>{i.sub}</Text>
              </View>
              <Text style={[styles.tlTime, { color: done ? colors.brandStrong : colors.faint }]}>{i.time}</Text>
            </View>
          );
        })}
        {items.some((i) => i.state === 'refused') ? <Text style={styles.tlSub}>A marcação recusada não vale. Peça um ajuste na aba Mês.</Text> : null}
      </View>

      {good ? (
        <Pressable onPress={() => router.push('/qr')} accessibilityRole="button" style={styles.qrLink}>
          <Ionicons name="qr-code-outline" size={15} color={colors.brand} />
          <Text style={styles.qrLinkText}>GPS fraco dentro do prédio? Ler o QR da portaria</Text>
        </Pressable>
      ) : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  avatar: { width: 44, height: 44, borderRadius: 22, backgroundColor: colors.accentSoft, borderWidth: 2, borderColor: colors.gold, alignItems: 'center', justifyContent: 'center', marginBottom: 4 },
  avatarText: { fontFamily: fonts.bold, fontSize: 15, color: colors.warning },
  hero: {
    backgroundColor: colors.sidebar,
    borderRadius: 26,
    padding: space[4],
    paddingBottom: space[5],
    alignItems: 'center',
    shadowColor: colors.sidebar,
    shadowOpacity: 0.28,
    shadowRadius: 18,
    shadowOffset: { width: 0, height: 10 },
    elevation: 6,
  },
  heroTop: { flexDirection: 'row', alignItems: 'center', gap: space[2], alignSelf: 'stretch' },
  chip: { flexDirection: 'row', alignItems: 'center', gap: 6, height: 30, paddingHorizontal: 11, borderRadius: radius.pill, flexShrink: 1 },
  chipText: { fontFamily: fonts.semibold, fontSize: 13, flexShrink: 1 },
  heroRight: { marginLeft: 'auto', flexShrink: 0, fontFamily: fonts.regular, fontSize: 12, color: '#c9bde8' },
  banner: {
    alignSelf: 'stretch',
    marginTop: space[3],
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    backgroundColor: 'rgba(95,176,240,0.14)',
    borderWidth: 1,
    borderColor: 'rgba(95,176,240,0.35)',
    borderRadius: 14,
    padding: 10,
  },
  bannerIcon: { width: 32, height: 32, borderRadius: 10, backgroundColor: 'rgba(95,176,240,0.2)', alignItems: 'center', justifyContent: 'center' },
  bannerTitle: { fontFamily: fonts.semibold, fontSize: 14, color: '#ffffff' },
  bannerSub: { fontFamily: fonts.regular, fontSize: 12, color: '#c9bde8' },
  bannerAction: { fontFamily: fonts.semibold, fontSize: 13, color: '#8cc6f5' },
  clock: { fontFamily: fonts.bold, fontSize: 52, letterSpacing: -1, color: '#ffffff', marginTop: space[4], fontVariant: ['tabular-nums'] },
  seconds: { fontFamily: fonts.medium, fontSize: 20, color: '#a99bd3', letterSpacing: 0 },
  ring: { marginTop: space[4], width: 180, height: 180, borderRadius: 90, padding: 7, backgroundColor: colors.gold },
  punch: { flex: 1, borderRadius: 90, backgroundColor: colors.brand, alignItems: 'center', justifyContent: 'center', gap: 6 },
  punchOff: { backgroundColor: '#4a4360' },
  punchText: { fontFamily: fonts.bold, fontSize: 18, color: colors.onBrand },
  hint: { fontFamily: fonts.regular, fontSize: 12.5, color: '#c9bde8', marginTop: space[3], textAlign: 'center' },
  warn: { flexDirection: 'row', gap: space[3], alignItems: 'flex-start', backgroundColor: '#fff8f7', borderWidth: 1, borderColor: '#f3cfc9', borderRadius: 18, padding: space[4] },
  warnIcon: { width: 38, height: 38, borderRadius: 12, backgroundColor: colors.dangerSoft, alignItems: 'center', justifyContent: 'center' },
  warnTitle: { fontFamily: fonts.semibold, fontSize: 14.5, color: colors.text },
  warnText: { fontFamily: fonts.regular, fontSize: 12.5, lineHeight: 18, color: colors.muted },
  warnActions: { flexDirection: 'row', flexWrap: 'wrap', gap: space[2], marginTop: space[2] },
  smallBtn: { flexDirection: 'row', alignItems: 'center', gap: 6, height: 32, paddingHorizontal: 11, borderRadius: radius.pill, backgroundColor: colors.brandSoft },
  smallBtnText: { fontFamily: fonts.semibold, fontSize: 13, color: colors.brand },
  card: { backgroundColor: colors.surface, borderRadius: 18, borderWidth: StyleSheet.hairlineWidth, borderColor: colors.border, paddingHorizontal: space[4], paddingVertical: 14 },
  cardHead: { flexDirection: 'row', alignItems: 'center', marginBottom: space[2] },
  cardTitle: { fontFamily: fonts.bold, fontSize: 15.5, color: colors.text },
  worked: { marginLeft: 'auto', fontFamily: fonts.regular, fontSize: 13, color: colors.muted },
  workedValue: { fontFamily: fonts.bold, color: colors.brandStrong },
  tlRow: { flexDirection: 'row', alignItems: 'center', gap: space[3], minHeight: 48 },
  tlLine: { position: 'absolute', left: 13, top: 34, bottom: -14, width: 2 },
  tlDot: { width: 28, height: 28, borderRadius: 14, alignItems: 'center', justifyContent: 'center' },
  tlDotNext: { borderWidth: 1.5, borderStyle: 'dashed', borderColor: colors.faint },
  tlKind: { fontFamily: fonts.semibold, fontSize: 15, color: colors.text },
  tlSub: { fontFamily: fonts.regular, fontSize: 12, color: colors.muted },
  tlTime: { fontFamily: fonts.bold, fontSize: 19, fontVariant: ['tabular-nums'] },
  qrLink: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: space[2] },
  qrLinkText: { fontFamily: fonts.semibold, fontSize: 13, color: colors.brand },
});
