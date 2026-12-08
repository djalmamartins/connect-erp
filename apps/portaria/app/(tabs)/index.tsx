import Ionicons from '@expo/vector-icons/Ionicons';
import { router, useFocusEffect } from 'expo-router';
import { setStatusBarStyle } from 'expo-status-bar';
import { useCallback, type ComponentProps, type ReactNode } from 'react';
import { Image, Platform, Pressable, RefreshControl, ScrollView, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import type { Summary, Visits } from '../../src/api/portaria';
import { useAuth } from '../../src/auth/AuthContext';
import { date } from '../../src/lib/format';
import { carrierLabel, firstName, greeting, isStale, timeOf, unitShort, waitingText } from '../../src/lib/portaria';
import { usePortaria } from '../../src/lib/usePortaria';
import { colors, fonts, space, TABLET_WIDTH } from '../../src/theme';
import { Avatar, ListCard, ListRow, SectionLabel, Tag, UnitTile } from '../../src/ui/blocks';
import { ErrorBox, Loading, TAB_BAR_SPACE } from '../../src/ui/kit';
import { reportTabScroll } from '../../src/ui/tabBarMotion';

type IconName = ComponentProps<typeof Ionicons>['name'];

/**
 * Início do turno (visual de 07/12, ADR 0795). No celular: topo vinho com o turno, as duas ações lado a lado,
 * ocorrência e achados em botões pequenos, os 4 números numa faixa, o que precisa de atenção e o dia do condomínio.
 * No tablet deitado: coluna vinho fixa com o turno e as ações; à direita tudo o mais, com quem está no prédio.
 */
export default function Home() {
  const { shift, device } = useAuth();
  const { width } = useWindowDimensions();
  const insets = useSafeAreaInsets();
  const wide = width >= TABLET_WIDTH;
  const summary = usePortaria((api) => api.summary());
  const visits = usePortaria((api) => (wide ? api.visits() : Promise.resolve(null as Visits | null)), [wide]);
  const s = summary.data;
  const place = device ? `${device.condominium.name}${device.gatehouse ? ` · ${device.gatehouse.name}` : ''}` : '';
  const name = shift?.staff.name ?? '';

  useFocusEffect(
    useCallback(() => {
      setStatusBarStyle('light');
      return () => setStatusBarStyle('dark');
    }, [wide]),
  );

  const reload = () => {
    void summary.reload();
    if (wide) void visits.reload();
  };
  const refresh = (
    <RefreshControl refreshing={summary.refreshing} onRefresh={reload} tintColor={wide ? colors.brand : colors.goldLight} colors={[colors.brand]} />
  );
  const onScroll = (e: { nativeEvent: { contentOffset: { y: number }; contentSize: { height: number }; layoutMeasurement: { height: number } } }) =>
    reportTabScroll({ y: e.nativeEvent.contentOffset.y, contentHeight: e.nativeEvent.contentSize.height, viewportHeight: e.nativeEvent.layoutMeasurement.height });

  const shiftChip = shift ? (
    <View style={styles.shiftChip}>
      <Ionicons name="time-outline" size={15} color={colors.onBrand} />
      <Text style={styles.shiftChipText}>
        No turno desde {timeOf(shift.started_at)} · fecha às {timeOf(shift.expires_at)}
      </Text>
    </View>
  ) : null;

  const body = summary.loading ? <Loading /> : summary.error ? <ErrorBox error={summary.error} onRetry={summary.reload} /> : s ? <Details s={s} visits={wide ? visits.data : null} wide={wide} /> : null;

  if (wide) {
    return (
      <View style={styles.tablet}>
        <ScrollView style={styles.side} contentContainerStyle={[styles.sideContent, { paddingTop: insets.top + space[5], paddingBottom: insets.bottom + space[5] }]}>
          <View style={styles.brand}>
            <Image source={require('../../assets/icon.png')} style={styles.brandIcon} accessibilityIgnoresInvertColors />
            <View style={{ flex: 1 }}>
              <Text style={styles.brandName}>Connect Portaria</Text>
              <Text style={styles.place}>{place}</Text>
            </View>
          </View>
          <Text style={[styles.hello, { fontSize: 34, marginTop: space[6] }]} accessibilityRole="header">
            {greeting()}, {firstName(name)}
          </Text>
          {shiftChip}
          <View style={{ gap: space[3], marginTop: space[6] }}>
            <WideAction icon="person-add" title="Chegou visitante" subtitle="Procure a unidade e registre a entrada" onPress={() => router.push('/buscar?para=visita')} />
            <WideAction icon="cube" title="Chegou encomenda" subtitle="Registre e avise o morador" onPress={() => router.push('/buscar?para=encomenda')} />
          </View>
          <View style={[styles.minis, { flexDirection: 'column' }]}>
            <MiniAction dark icon="alert-circle-outline" title="Ocorrência" onPress={() => router.push('/ocorrencia')} />
            <MiniAction dark icon="search-outline" title="Achados e perdidos" onPress={() => router.push('/achados')} />
          </View>
        </ScrollView>
        <ScrollView
          style={{ flex: 1 }}
          contentContainerStyle={{ padding: space[5], paddingTop: insets.top + space[5], paddingBottom: insets.bottom + TAB_BAR_SPACE, gap: space[3] }}
          refreshControl={refresh}
          onScroll={onScroll}
          scrollEventThrottle={16}
        >
          {body}
        </ScrollView>
      </View>
    );
  }

  return (
    <ScrollView
      style={{ flex: 1, backgroundColor: colors.canvas }}
      contentContainerStyle={{ paddingBottom: insets.bottom + TAB_BAR_SPACE }}
      refreshControl={refresh}
      onScroll={onScroll}
      scrollEventThrottle={16}
    >
      {Platform.OS === 'ios' ? <View style={styles.overscroll} /> : null}
      <View style={[styles.hero, { paddingTop: insets.top + space[4] }]}>
        <View style={{ flexDirection: 'row', alignItems: 'flex-start', gap: space[3] }}>
          <View style={{ flex: 1 }}>
            <Text style={styles.eyebrow} numberOfLines={2}>
              {place}
            </Text>
            <Text style={styles.hello} accessibilityRole="header">
              {greeting()}, {firstName(name)}
            </Text>
          </View>
          {name ? <Avatar name={name} color={colors.goldDeep} size={44} /> : null}
        </View>
        {shiftChip}
      </View>
      <View style={styles.content}>
        <View style={styles.tiles}>
          <ActionTile icon="person-add" title="Chegou visitante" subtitle="Registrar entrada" onPress={() => router.push('/buscar?para=visita')} />
          <ActionTile icon="cube" title="Chegou encomenda" subtitle="Avisar o morador" onPress={() => router.push('/buscar?para=encomenda')} />
        </View>
        <View style={styles.minis}>
          <MiniAction icon="alert-circle-outline" title="Ocorrência" onPress={() => router.push('/ocorrencia')} />
          <MiniAction icon="search-outline" title="Achados e perdidos" onPress={() => router.push('/achados')} />
        </View>
        {body}
      </View>
    </ScrollView>
  );
}

function Details({ s, visits, wide }: { s: Summary; visits: Visits | null; wide: boolean }) {
  const stale = s.oldest_deliveries.filter((d) => isStale(d.waiting_days));
  const waiting = stale.length ? stale : s.oldest_deliveries;
  const note = s.logbook[0];
  const attention = (
    <View style={{ gap: space[2] }}>
      <SectionLabel icon={stale.length ? 'warning' : undefined} tone={stale.length ? 'warning' : 'brand'}>
        {stale.length ? 'Precisa de atenção' : 'Encomendas na portaria'}
      </SectionLabel>
      {waiting.length === 0 ? (
        <ListCard>
          <ListRow left={<UnitTile icon="checkmark" tone="success" />} title="Nenhuma encomenda parada" subtitle="Tudo entregue aos moradores." />
        </ListCard>
      ) : (
        <ListCard>
          {waiting.map((d) => (
            <ListRow
              key={d.id}
              left={<UnitTile text={unitShort(d.unit)} tone={isStale(d.waiting_days) ? 'warning' : 'brand'} />}
              title={d.recipient}
              subtitle={`${carrierLabel(d.carrier)} · desde ${date(d.received_on).slice(0, 5)}`}
              right={<Tag icon="time" text={d.waiting_days > 1 ? `${d.waiting_days} dias` : waitingText(d.waiting_days)} tone={isStale(d.waiting_days) ? 'warning' : 'neutral'} />}
              onPress={() => router.push('/encomendas')}
            />
          ))}
        </ListCard>
      )}
    </View>
  );
  const today = (
    <View style={{ gap: space[2] }}>
      <SectionLabel>Hoje no condomínio</SectionLabel>
      <ListCard>
        {s.reservations.length === 0 ? (
          <ListRow left={<UnitTile icon="calendar-outline" />} title="Nenhuma reserva hoje" subtitle={date(s.today)} />
        ) : (
          s.reservations.map((r) => (
            <ListRow
              key={r.id}
              left={<UnitTile text={r.starts ?? '—'} size={46} />}
              title={r.area}
              subtitle={`${r.unit}${r.ends ? ` · até ${r.ends}` : ''}`}
              right={r.confirmed ? undefined : <Tag text="a confirmar" />}
            />
          ))
        )}
      </ListCard>
    </View>
  );
  const book = (
    <View style={{ gap: space[2] }}>
      <SectionLabel>Último recado do livro</SectionLabel>
      <ListCard>
        <ListRow
          left={<UnitTile icon="book" />}
          title={note ? `${timeOf(note.created_at)} · ${note.staff_name}` : 'Livro da portaria'}
          subtitle={note ? note.body : 'Nada anotado nos últimos 3 dias.'}
          onPress={() => router.push('/turno')}
        />
      </ListCard>
    </View>
  );
  const strip = (
    <View style={styles.strip}>
      {[
        [s.inside_now, wide ? 'no prédio agora' : 'no prédio', '/visitas'],
        [s.expected_visits, wide ? 'visitas previstas' : 'previstas', '/visitas'],
        [s.deliveries_waiting, 'encomendas', '/encomendas'],
        [s.open_occurrences, wide ? 'ocorrências abertas' : 'ocorrências', '/turno'],
      ].map(([n, l, to], i) => (
        <Pressable key={i} onPress={() => router.push(to as never)} accessibilityRole="button" accessibilityLabel={`${n} ${l}`} style={[styles.stripItem, i > 0 && styles.stripDivider]}>
          <Text style={[styles.stripNumber, wide && { fontSize: 30 }]}>{n}</Text>
          <Text style={styles.stripLabel}>{l}</Text>
        </Pressable>
      ))}
    </View>
  );

  if (!wide) {
    return (
      <>
        {strip}
        {attention}
        {today}
        {book}
      </>
    );
  }
  return (
    <>
      {strip}
      <View style={{ flexDirection: 'row', gap: space[4], alignItems: 'flex-start' }}>
        <View style={{ flex: 1, gap: space[3] }}>
          {attention}
          <View style={{ gap: space[2] }}>
            <SectionLabel count={visits?.inside.length}>No prédio agora</SectionLabel>
            <ListCard>
              {!visits || visits.inside.length === 0 ? (
                <ListRow left={<UnitTile icon="walk" />} title="Ninguém de fora no prédio" />
              ) : (
                visits.inside.map((p) => (
                  <ListRow
                    key={p.id}
                    left={<Text style={styles.time}>{p.entered_time}</Text>}
                    title={p.name}
                    subtitle={p.unit ?? 'Área comum'}
                    right={<Text style={styles.link}>Saiu</Text>}
                    onPress={() => router.push('/visitas')}
                  />
                ))
              )}
            </ListCard>
          </View>
        </View>
        <View style={{ flex: 1, gap: space[3] }}>
          {today}
          {book}
        </View>
      </View>
    </>
  );
}

function ActionTile({ icon, title, subtitle, onPress }: { icon: IconName; title: string; subtitle: string; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={title} style={({ pressed }) => [styles.tile, pressed && { opacity: 0.85 }]}>
      <View style={styles.tileTop}>
        <View style={styles.tileIcon}>
          <Ionicons name={icon} size={24} color={colors.onBrand} />
        </View>
        <Ionicons name="chevron-forward" size={18} color="rgba(255,255,255,0.7)" />
      </View>
      <View>
        <Text style={styles.tileTitle}>{title}</Text>
        <Text style={styles.tileSub}>{subtitle}</Text>
      </View>
    </Pressable>
  );
}

function WideAction({ icon, title, subtitle, onPress }: { icon: IconName; title: string; subtitle: string; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={title} style={({ pressed }) => [styles.wide, pressed && { opacity: 0.85 }]}>
      <View style={[styles.tileIcon, { width: 54, height: 54, borderRadius: 15 }]}>
        <Ionicons name={icon} size={28} color={colors.onBrand} />
      </View>
      <View style={{ flex: 1 }}>
        <Text style={[styles.tileTitle, { fontSize: 20 }]}>{title}</Text>
        <Text style={[styles.tileSub, { fontSize: 13.5 }]}>{subtitle}</Text>
      </View>
      <Ionicons name="chevron-forward" size={22} color={colors.onBrand} />
    </Pressable>
  );
}

function MiniAction({ icon, title, onPress, dark }: { icon: IconName; title: string; onPress: () => void; dark?: boolean }): ReactNode {
  return (
    <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={title} style={({ pressed }) => [styles.mini, dark && styles.miniDark, pressed && { opacity: 0.75 }]}>
      <Ionicons name={icon} size={19} color={dark ? colors.onBrand : colors.brandStrong} />
      <Text style={[styles.miniText, dark && { color: colors.onBrand }]} numberOfLines={2}>
        {title}
      </Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  overscroll: { position: 'absolute', top: -600, left: 0, right: 0, height: 600, backgroundColor: colors.dark },
  hero: { backgroundColor: colors.dark, paddingHorizontal: space[4], paddingBottom: 62, borderBottomLeftRadius: 26, borderBottomRightRadius: 26 },
  eyebrow: { fontFamily: fonts.semibold, fontSize: 12, letterSpacing: 0.8, textTransform: 'uppercase', color: colors.darkMuted },
  hello: { fontFamily: fonts.bold, fontSize: 30, letterSpacing: -0.5, color: colors.onBrand, marginTop: 4 },
  shiftChip: { flexDirection: 'row', alignItems: 'center', gap: 6, alignSelf: 'flex-start', marginTop: space[3], backgroundColor: 'rgba(255,255,255,0.12)', borderRadius: 15, height: 30, paddingHorizontal: 12 },
  shiftChipText: { fontFamily: fonts.medium, fontSize: 13, color: colors.onBrand },
  content: { paddingHorizontal: space[4], marginTop: -46, gap: space[3] },
  tiles: { flexDirection: 'row', gap: 10 },
  tile: {
    flex: 1,
    minHeight: 132,
    borderRadius: 20,
    backgroundColor: colors.brand,
    padding: space[4],
    justifyContent: 'space-between',
    borderWidth: 1,
    borderColor: 'rgba(241,215,125,0.35)',
    shadowColor: '#22191c',
    shadowOpacity: 0.22,
    shadowRadius: 18,
    shadowOffset: { width: 0, height: 10 },
    elevation: 5,
  },
  tileTop: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  tileIcon: { width: 44, height: 44, borderRadius: 13, backgroundColor: 'rgba(255,255,255,0.18)', alignItems: 'center', justifyContent: 'center' },
  tileTitle: { fontFamily: fonts.bold, fontSize: 17, color: colors.onBrand, marginTop: space[3] },
  tileSub: { fontFamily: fonts.regular, fontSize: 12.5, color: 'rgba(255,255,255,0.78)', marginTop: 2 },
  minis: { flexDirection: 'row', gap: 10, marginTop: space[1] },
  mini: { flex: 1, minHeight: 48, borderRadius: 14, backgroundColor: colors.surface, borderWidth: StyleSheet.hairlineWidth, borderColor: colors.border, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: space[2], paddingHorizontal: space[2] },
  miniDark: { flex: 0, backgroundColor: 'transparent', borderColor: 'rgba(255,255,255,0.25)', borderWidth: 1, height: 52 },
  miniText: { fontFamily: fonts.semibold, fontSize: 14, color: colors.text, flexShrink: 1 },
  strip: { flexDirection: 'row', backgroundColor: colors.surface, borderRadius: 18, borderWidth: StyleSheet.hairlineWidth, borderColor: colors.border, paddingVertical: space[3] },
  stripItem: { flex: 1, alignItems: 'center' },
  stripDivider: { borderLeftWidth: StyleSheet.hairlineWidth, borderLeftColor: colors.border },
  stripNumber: { fontFamily: fonts.bold, fontSize: 24, color: colors.brandStrong },
  stripLabel: { fontFamily: fonts.regular, fontSize: 12, color: colors.muted, textAlign: 'center' },
  tablet: { flex: 1, flexDirection: 'row', backgroundColor: colors.canvas },
  side: { width: 400, maxWidth: '38%', flexGrow: 0, backgroundColor: colors.dark },
  sideContent: { paddingHorizontal: space[5] },
  brand: { flexDirection: 'row', alignItems: 'center', gap: space[3] },
  brandIcon: { width: 46, height: 46, borderRadius: 12 },
  brandName: { fontFamily: fonts.bold, fontSize: 16, color: colors.onBrand },
  place: { fontFamily: fonts.regular, fontSize: 12.5, color: colors.darkMuted },
  wide: { flexDirection: 'row', alignItems: 'center', gap: space[3], minHeight: 104, borderRadius: 20, backgroundColor: colors.brand, borderWidth: 1.5, borderColor: colors.gold, paddingHorizontal: space[5] },
  time: { fontFamily: fonts.bold, fontSize: 15, color: colors.text, width: 48 },
  link: { fontFamily: fonts.semibold, fontSize: 14, color: colors.brandStrong },
});
