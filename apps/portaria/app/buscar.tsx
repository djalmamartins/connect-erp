import Ionicons from '@expo/vector-icons/Ionicons';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { Platform, Pressable, StyleSheet, Text, TextInput, useWindowDimensions, View } from 'react-native';
import { ApiError } from '../src/api/client';
import type { UnitOption } from '../src/api/portaria';
import { useAuth, useGuard } from '../src/auth/AuthContext';
import { groupByFloor, unitRest, unitShort } from '../src/lib/portaria';
import { colors, fonts, space, TABLET_WIDTH } from '../src/theme';
import { SectionLabel, Tag } from '../src/ui/blocks';
import { Empty, ErrorBox, Loading, Screen } from '../src/ui/kit';

/**
 * Procura a unidade (número, bloco ou nome do morador) antes de registrar a visita ou a encomenda.
 * Visual de 07/12 (ADR 0795): busca grande e unidades em quadrados por andar, com o número em destaque.
 */
export default function SearchUnit() {
  const { para } = useLocalSearchParams<{ para?: string }>();
  const mode = para === 'encomenda' ? 'encomenda' : 'visita';
  const { api } = useAuth();
  const guard = useGuard();
  const { width } = useWindowDimensions();
  const [q, setQ] = useState('');
  const [items, setItems] = useState<UnitOption[] | null>(null);
  const [error, setError] = useState<ApiError | null>(null);
  const [loading, setLoading] = useState(true);
  const columns = width >= TABLET_WIDTH ? 6 : 3;
  const big = q.trim().length > 0 && (items?.length ?? 0) <= 4;

  useEffect(() => {
    let alive = true;
    setLoading(true);
    const t = setTimeout(() => {
      guard(() => api.units(q))
        .then((r) => alive && (setItems(r), setError(null)))
        .catch((e) => alive && setError(e instanceof ApiError ? e : new ApiError(0, 'unknown', 'Não foi possível buscar.')))
        .finally(() => alive && setLoading(false));
    }, 250);
    return () => {
      alive = false;
      clearTimeout(t);
    };
  }, [q, api, guard]);

  return (
    <Screen
      back="close"
      title="Para qual unidade?"
      right={<Tag icon={mode === 'encomenda' ? 'cube' : 'person-add'} text={mode === 'encomenda' ? 'Chegou encomenda' : 'Chegou visitante'} tone="brand" />}
    >
      <View style={[styles.search, q ? styles.searchOn : null]}>
        <Ionicons name="search" size={20} color={colors.muted} />
        <TextInput
          value={q}
          onChangeText={setQ}
          placeholder="Ex.: 101, Bloco B, Ana"
          placeholderTextColor={colors.faint}
          autoFocus
          autoCorrect={false}
          returnKeyType="search"
          accessibilityLabel="Unidade ou morador"
          style={styles.input}
        />
        {q ? (
          <Pressable onPress={() => setQ('')} accessibilityRole="button" accessibilityLabel="Limpar a busca" hitSlop={10}>
            <Ionicons name="close-circle" size={20} color={colors.faint} />
          </Pressable>
        ) : null}
      </View>
      <Text style={styles.hint}>Número, bloco ou primeiro nome do morador</Text>
      {loading && !items ? (
        <Loading />
      ) : error ? (
        <ErrorBox error={error} />
      ) : !items?.length ? (
        <Empty text="Nenhuma unidade encontrada." />
      ) : (
        groupByFloor(items).map((g) => (
          <View key={g.label} style={{ gap: space[2] }}>
            <SectionLabel>{g.label}</SectionLabel>
            <View style={styles.grid}>
              {g.items.map((u) => (
                <Pressable
                  key={u.id}
                  onPress={() => router.replace(`/unidade/${u.id}?para=${mode}`)}
                  accessibilityRole="button"
                  accessibilityLabel={u.label}
                  style={({ pressed }) => [styles.unit, { width: `${100 / (big ? 2 : columns)}%` }, pressed && { opacity: 0.7 }]}
                >
                  <View style={[styles.unitInner, big && styles.unitBig]}>
                    <Text style={[styles.unitNumber, big && { fontSize: 30 }]}>{unitShort(u.label)}</Text>
                    {big ? <Text style={styles.unitLabel} numberOfLines={1}>{u.label}</Text> : unitRest(u.label) ? <Text style={styles.unitLabel} numberOfLines={1}>{unitRest(u.label)}</Text> : null}
                  </View>
                </Pressable>
              ))}
            </View>
          </View>
        ))
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  search: { flexDirection: 'row', alignItems: 'center', gap: space[3], minHeight: 58, borderRadius: 16, borderWidth: 1.5, borderColor: colors.border, backgroundColor: colors.surface, paddingHorizontal: space[4] },
  searchOn: { borderColor: colors.brand, borderWidth: 2 },
  // Na web (só desenvolvimento e prints) tira o contorno de foco do navegador: a borda vinho já mostra o foco.
  input: { flex: 1, fontFamily: fonts.semibold, fontSize: 20, color: colors.text, paddingVertical: space[2], ...(Platform.OS === 'web' ? ({ outlineStyle: 'none' } as object) : null) },
  hint: { fontFamily: fonts.regular, fontSize: 13, color: colors.muted, marginTop: -space[1] },
  grid: { flexDirection: 'row', flexWrap: 'wrap', marginHorizontal: -5 },
  unit: { padding: 5 },
  unitInner: { minHeight: 58, borderRadius: 14, backgroundColor: colors.surface, borderWidth: StyleSheet.hairlineWidth, borderColor: colors.border, alignItems: 'center', justifyContent: 'center', paddingHorizontal: space[2] },
  unitBig: { minHeight: 104, alignItems: 'flex-start', paddingHorizontal: space[4], borderWidth: 1.5, borderColor: colors.accentLine },
  unitNumber: { fontFamily: fonts.bold, fontSize: 19, color: colors.brandStrong },
  unitLabel: { fontFamily: fonts.regular, fontSize: 12.5, color: colors.muted, marginTop: 2 },
});
