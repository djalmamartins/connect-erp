import Ionicons from '@expo/vector-icons/Ionicons';
import { useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { ApiError } from '../src/api/client';
import type { Staff } from '../src/api/portaria';
import { useAuth } from '../src/auth/AuthContext';
import { greeting, PIN_LENGTH, pinPress } from '../src/lib/portaria';
import { colors, fonts, radius, space } from '../src/theme';
import { Body, Button, Card, Empty } from '../src/ui/kit';

const KEYS = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '', '0', 'apagar'];

/** "Quem está no turno?": o porteiro toca no nome e digita o PIN de 4 números (5 erros travam 15 min). */
export default function SignIn() {
  const { device, staff, startShift, refreshStaff } = useAuth();
  const insets = useSafeAreaInsets();
  const [who, setWho] = useState<Staff | null>(null);
  const [pin, setPin] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);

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

  return (
    <ScrollView contentContainerStyle={[styles.wrap, { paddingTop: insets.top + space[6], paddingBottom: insets.bottom + space[6] }]}>
      <View style={styles.inner}>
        <Text style={styles.eyebrow}>{device ? `${device.condominium.name}${device.gatehouse ? ` · ${device.gatehouse.name}` : ''}` : 'Portaria'}</Text>
        <Text style={styles.title} accessibilityRole="header">
          {who ? `${greeting()}, ${who.name.split(' ')[0]}` : 'Quem está no turno?'}
        </Text>
        {!who ? (
          <>
            {staff.length === 0 ? (
              <Empty text="Nenhum porteiro cadastrado para este condomínio. A Connect cadastra em Portaria › App da portaria." />
            ) : (
              <View style={styles.grid}>
                {staff.map((s) => (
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
                    <View style={styles.avatar}>
                      <Text style={styles.avatarText}>{s.name.slice(0, 1).toUpperCase()}</Text>
                    </View>
                    <Text style={styles.personName} numberOfLines={2}>
                      {s.name}
                    </Text>
                  </Pressable>
                ))}
              </View>
            )}
            <Button title="Atualizar a lista" variant="secondary" onPress={reload} busy={refreshing} />
          </>
        ) : (
          <Card style={{ alignItems: 'center', gap: space[4] }}>
            <Body muted>Digite o seu PIN de {PIN_LENGTH} números</Body>
            <View style={styles.dots} accessibilityLabel={`${pin.length} de ${PIN_LENGTH} números digitados`}>
              {Array.from({ length: PIN_LENGTH }, (_, i) => (
                <View key={i} style={[styles.dot, i < pin.length && styles.dotOn]} />
              ))}
            </View>
            {error ? <Text style={styles.error}>{error}</Text> : null}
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
                    style={({ pressed }) => [styles.key, styles.keyOn, pressed && { backgroundColor: colors.brandSoft }]}
                  >
                    {k === 'apagar' ? <Ionicons name="backspace-outline" size={26} color={colors.text} /> : <Text style={styles.keyText}>{k}</Text>}
                  </Pressable>
                ),
              )}
            </View>
            <Button title="Não sou eu" variant="secondary" onPress={() => setWho(null)} />
          </Card>
        )}
      </View>
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  wrap: { flexGrow: 1, padding: space[4], backgroundColor: colors.canvas },
  inner: { width: '100%', maxWidth: 560, alignSelf: 'center', gap: space[4] },
  eyebrow: { fontFamily: fonts.semibold, fontSize: 13, letterSpacing: 0.6, textTransform: 'uppercase', color: colors.muted },
  title: { fontFamily: fonts.bold, fontSize: 30, color: colors.text },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: space[3] },
  person: {
    width: 150,
    flexGrow: 1,
    backgroundColor: colors.surface,
    borderRadius: radius.lg,
    borderWidth: StyleSheet.hairlineWidth,
    borderColor: colors.border,
    padding: space[4],
    alignItems: 'center',
    gap: space[2],
  },
  avatar: { width: 56, height: 56, borderRadius: 28, backgroundColor: colors.brand, alignItems: 'center', justifyContent: 'center' },
  avatarText: { fontFamily: fonts.bold, fontSize: 24, color: colors.onBrand },
  personName: { fontFamily: fonts.semibold, fontSize: 15, color: colors.text, textAlign: 'center' },
  dots: { flexDirection: 'row', gap: space[4] },
  dot: { width: 18, height: 18, borderRadius: 9, borderWidth: 2, borderColor: colors.brand },
  dotOn: { backgroundColor: colors.brand },
  error: { fontFamily: fonts.medium, fontSize: 14, color: colors.danger, textAlign: 'center' },
  pad: { flexDirection: 'row', flexWrap: 'wrap', width: 3 * 84 + 2 * 14, gap: 14 },
  key: { width: 84, height: 72, borderRadius: radius.lg, alignItems: 'center', justifyContent: 'center' },
  keyOn: { backgroundColor: colors.surfaceMuted },
  keyText: { fontFamily: fonts.semibold, fontSize: 28, color: colors.text },
});
