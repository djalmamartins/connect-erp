import Ionicons from '@expo/vector-icons/Ionicons';
import { useEffect, useState } from 'react';
import { ActivityIndicator, Image, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { ApiError } from '../src/api/client';
import type { Staff } from '../src/api/portaria';
import { useAuth } from '../src/auth/AuthContext';
import { firstName, greeting, PIN_LENGTH, pinPress } from '../src/lib/portaria';
import { colors, fonts, radius, space } from '../src/theme';
import { Avatar } from '../src/ui/blocks';

const KEYS = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '', '0', 'apagar'];
/** Cor das iniciais de cada porteiro, na ordem da lista: dá para achar o nome de longe. */
const AVATAR_COLORS = [colors.goldDeep, '#2b8f86', '#5b78c2', '#b0588c', '#7a1d36', '#6d7b3a'];

/**
 * "Quem está no turno?": o porteiro toca no nome e digita o PIN de 4 números (5 erros travam 15 min).
 * Visual de 07/12 (ADR 0795): fundo vinho escuro, cartões com iniciais coloridas e teclado redondo com pontos dourados.
 */
export default function SignIn() {
  const { device, staff, startShift, refreshStaff } = useAuth();
  const insets = useSafeAreaInsets();
  const [who, setWho] = useState<Staff | null>(null);
  const [pin, setPin] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);
  const colorOf = (s: Staff) => AVATAR_COLORS[Math.max(0, staff.findIndex((x) => x.id === s.id)) % AVATAR_COLORS.length];

  useEffect(() => {
    if (pin.length !== PIN_LENGTH || !who || busy) return;
    setBusy(true);
    setError(null);
    startShift(who.id, pin)
      .catch((e) => {
        setError(e instanceof ApiError ? e.message : 'Não foi possível entrar. Tente de novo.');
        setPin('');
      })
      .finally(() => setBusy(false));
  }, [pin, who, busy, startShift]);

  async function reload() {
    setRefreshing(true);
    try {
      await refreshStaff();
    } catch {
      // Sem rede: fica a lista que já estava.
    } finally {
      setRefreshing(false);
    }
  }

  const place = device ? `${device.condominium.name}${device.gatehouse ? ` · ${device.gatehouse.name}` : ''}` : 'Portaria';

  return (
    <ScrollView style={{ backgroundColor: colors.dark }} contentContainerStyle={[styles.wrap, { paddingTop: insets.top + space[6], paddingBottom: insets.bottom + space[6] }]}>
      <View style={styles.inner}>
        {!who ? (
          <>
            <View style={styles.brand}>
              <Image source={require('../assets/icon.png')} style={styles.icon} accessibilityIgnoresInvertColors />
              <View style={{ flex: 1 }}>
                <Text style={styles.brandName}>Connect Portaria</Text>
                <Text style={styles.place} numberOfLines={2}>
                  {place}
                </Text>
              </View>
            </View>
            <Text style={styles.title} accessibilityRole="header">
              Quem está no turno?
            </Text>
            <Text style={styles.lead}>Toque no seu nome e digite o PIN.</Text>
            {staff.length === 0 ? (
              <Text style={styles.empty}>Nenhum porteiro cadastrado para este condomínio. A Connect cadastra em Portaria › App da portaria.</Text>
            ) : (
              <View style={styles.grid}>
                {staff.map((s) => {
                  const [first, ...rest] = s.name.trim().split(/\s+/);
                  const second = rest.length > 1 ? rest.slice(0, -1).join(' ') : '';
                  const last = rest.length ? rest[rest.length - 1] : '';
                  return (
                    <Pressable
                      key={s.id}
                      onPress={() => {
                        setWho(s);
                        setPin('');
                        setError(null);
                      }}
                      accessibilityRole="button"
                      accessibilityLabel={s.name}
                      style={({ pressed }) => [styles.person, pressed && { opacity: 0.7 }]}
                    >
                      <Avatar name={s.name} color={colorOf(s)} size={64} />
                      <Text style={styles.personName} numberOfLines={2}>
                        {[first, second].filter(Boolean).join(' ')}
                      </Text>
                      {last ? <Text style={styles.personLast}>{last}</Text> : null}
                    </Pressable>
                  );
                })}
              </View>
            )}
            <Pressable onPress={reload} disabled={refreshing} accessibilityRole="button" style={styles.link}>
              {refreshing ? <ActivityIndicator color={colors.goldLight} /> : <Ionicons name="refresh" size={17} color={colors.goldLight} />}
              <Text style={styles.linkText}>Atualizar a lista</Text>
            </Pressable>
          </>
        ) : (
          <View style={{ alignItems: 'center', gap: space[2] }}>
            <Avatar name={who.name} color={colorOf(who)} size={84} />
            <Text style={[styles.title, { textAlign: 'center', marginTop: space[3] }]} accessibilityRole="header">
              {greeting()}, {firstName(who.name)}
            </Text>
            <Text style={styles.lead}>Digite o seu PIN de {PIN_LENGTH} números</Text>
            <View style={styles.dots} accessibilityLabel={`${pin.length} de ${PIN_LENGTH} números digitados`}>
              {Array.from({ length: PIN_LENGTH }, (_, i) => (
                <View key={i} style={[styles.dot, i < pin.length && styles.dotOn]} />
              ))}
            </View>
            {error ? <Text style={styles.error}>{error}</Text> : <View style={{ height: 20 }} />}
            <View style={styles.pad}>
              {KEYS.map((k, i) =>
                k === '' ? (
                  <View key={i} style={styles.key} />
                ) : (
                  <Pressable
                    key={i}
                    disabled={busy}
                    onPress={() => setPin((p) => pinPress(p, k))}
                    accessibilityRole="button"
                    accessibilityLabel={k === 'apagar' ? 'Apagar' : k}
                    style={({ pressed }) => [styles.key, k !== 'apagar' && styles.keyOn, pressed && { backgroundColor: 'rgba(255,255,255,0.22)' }]}
                  >
                    {k === 'apagar' ? <Ionicons name="backspace-outline" size={28} color={colors.onBrand} /> : <Text style={styles.keyText}>{k}</Text>}
                  </Pressable>
                ),
              )}
            </View>
            {busy ? <ActivityIndicator color={colors.goldLight} style={{ marginTop: space[3] }} /> : null}
            <Pressable onPress={() => setWho(null)} accessibilityRole="button" style={styles.link}>
              <Text style={styles.notMe}>Não sou {firstName(who.name)}</Text>
            </Pressable>
          </View>
        )}
      </View>
    </ScrollView>
  );
}

const KEY = 80;
const styles = StyleSheet.create({
  wrap: { flexGrow: 1, padding: space[4], backgroundColor: colors.dark },
  inner: { width: '100%', maxWidth: 560, alignSelf: 'center', gap: space[3] },
  brand: { flexDirection: 'row', alignItems: 'center', gap: space[3], marginBottom: space[5] },
  icon: { width: 52, height: 52, borderRadius: 13 },
  brandName: { fontFamily: fonts.bold, fontSize: 17, color: colors.onBrand },
  place: { fontFamily: fonts.regular, fontSize: 13, color: colors.darkMuted },
  title: { fontFamily: fonts.bold, fontSize: 30, letterSpacing: -0.5, color: colors.onBrand },
  lead: { fontFamily: fonts.regular, fontSize: 15, color: colors.darkMuted, marginBottom: space[2] },
  empty: { fontFamily: fonts.regular, fontSize: 15, lineHeight: 22, color: colors.darkMuted, backgroundColor: colors.darkSoft, padding: space[4], borderRadius: radius.lg },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: space[3] },
  person: {
    width: 150,
    flexGrow: 1,
    flexBasis: '40%',
    backgroundColor: colors.darkSoft,
    borderRadius: 20,
    borderWidth: 1,
    borderColor: colors.darkLine,
    paddingVertical: space[5],
    paddingHorizontal: space[3],
    alignItems: 'center',
    gap: 2,
  },
  personName: { fontFamily: fonts.semibold, fontSize: 15.5, color: colors.onBrand, textAlign: 'center', marginTop: space[3] },
  personLast: { fontFamily: fonts.regular, fontSize: 13, color: colors.darkMuted, textAlign: 'center' },
  link: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: space[2], paddingVertical: space[4] },
  linkText: { fontFamily: fonts.semibold, fontSize: 15, color: colors.goldLight },
  notMe: { fontFamily: fonts.semibold, fontSize: 15, color: colors.darkMuted },
  dots: { flexDirection: 'row', gap: 22, marginTop: space[5] },
  dot: { width: 18, height: 18, borderRadius: 9, borderWidth: 2, borderColor: 'rgba(255,255,255,0.5)' },
  dotOn: { backgroundColor: colors.goldLight, borderColor: colors.goldLight },
  error: { fontFamily: fonts.medium, fontSize: 14, color: '#ffb4a8', textAlign: 'center', minHeight: 20 },
  pad: { flexDirection: 'row', flexWrap: 'wrap', width: 3 * KEY + 2 * 26, columnGap: 26, rowGap: 16, marginTop: space[2] },
  key: { width: KEY, height: KEY, borderRadius: KEY / 2, alignItems: 'center', justifyContent: 'center' },
  keyOn: { backgroundColor: 'rgba(255,255,255,0.1)' },
  keyText: { fontFamily: fonts.medium, fontSize: 32, color: colors.onBrand },
});
