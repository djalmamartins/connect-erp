import Ionicons from '@expo/vector-icons/Ionicons';
import { router } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useAuth } from '../../src/auth/AuthContext';
import { hm } from '../../src/lib/clock';
import { today } from '../../src/lib/format';
import { useResource } from '../../src/lib/useResource';
import { groupByDay, matchReceipt, receiptKinds, shortDay } from '../../src/lib/visual';
import { colors, fonts, space } from '../../src/theme';
import { Empty, ErrorBox, Loading, Screen } from '../../src/ui/kit';

/** Comprovantes das marcações mais recentes (até 60), separados por dia, com busca por dia ou NSR (ADR 0798). */
export default function Comprovantes() {
  const { api } = useAuth();
  const { data, error, loading, refreshing, reload } = useResource(() => api.receipts(), []);
  const [q, setQ] = useState('');
  const list = (data ?? []).filter((r) => matchReceipt(r, q));
  const groups = groupByDay(list);
  const todayIso = today();

  return (
    <Screen title="Comprovantes" eyebrow="Uma via de cada marcação" tab refreshing={refreshing} onRefresh={reload}>
      <View style={styles.search}>
        <Ionicons name="search" size={17} color={colors.faint} />
        <TextInput
          value={q}
          onChangeText={setQ}
          placeholder="Buscar por dia ou NSR"
          placeholderTextColor={colors.faint}
          accessibilityLabel="Buscar comprovante por dia ou NSR"
          returnKeyType="search"
          style={styles.searchInput}
        />
        {q ? (
          <Pressable onPress={() => setQ('')} accessibilityRole="button" accessibilityLabel="Limpar a busca" hitSlop={8}>
            <Ionicons name="close-circle" size={18} color={colors.faint} />
          </Pressable>
        ) : null}
      </View>
      {error ? <ErrorBox error={error} onRetry={reload} /> : null}
      {!data && loading ? <Loading /> : null}
      {data && data.length === 0 ? <Empty text="Nenhuma marcação ainda." /> : null}
      {data && data.length > 0 && list.length === 0 ? <Empty text="Nenhum comprovante com essa busca." /> : null}
      {groups.map((g) => {
        const k = receiptKinds(g.items);
        return (
          <View key={g.date} style={styles.group}>
            <View style={styles.groupHead}>
              <Text style={styles.groupTitle}>{g.date === todayIso ? `Hoje, ${shortDay(g.date)}` : shortDay(g.date).replace(/^./, (c) => c.toUpperCase())}</Text>
              <Text style={styles.groupCount}>{g.items.length === 1 ? '1 marcação' : `${g.items.length} marcações`}</Text>
            </View>
            {g.items.map((r) => {
              const kind = k.get(r.id) ?? 'Entrada';
              const entry = kind === 'Entrada';
              const method = r.method === 'qr' ? 'QR' : r.method === 'adjustment' ? 'ajuste' : 'GPS';
              return (
                <Pressable
                  key={r.id}
                  onPress={() => router.push({ pathname: '/comprovante', params: { data: JSON.stringify(r), tipo: kind } })}
                  accessibilityRole="button"
                  accessibilityLabel={`${kind} às ${hm(r.punched_at)}, NSR ${r.nsr}`}
                  style={({ pressed }) => [styles.row, pressed && { opacity: 0.7 }]}
                >
                  <View style={[styles.icon, { backgroundColor: entry ? colors.successSoft : colors.accentSoft }]}>
                    <Ionicons name={entry ? 'log-in-outline' : 'log-out-outline'} size={18} color={entry ? colors.success : colors.goldStrong} />
                  </View>
                  <View style={{ flex: 1 }}>
                    <Text style={styles.title}>
                      {kind} <Text style={styles.time}>{hm(r.punched_at)}</Text>
                    </Text>
                    <Text style={styles.sub} numberOfLines={1}>
                      NSR {r.nsr} · {r.place ?? '—'} · {method}
                      {r.offline ? ' · sem internet' : ''}
                    </Text>
                  </View>
                  <Ionicons name="chevron-forward" size={17} color={colors.faint} />
                </Pressable>
              );
            })}
          </View>
        );
      })}
    </Screen>
  );
}

const styles = StyleSheet.create({
  search: { flexDirection: 'row', alignItems: 'center', gap: space[2], height: 44, borderRadius: 13, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, paddingHorizontal: space[3] },
  searchInput: { flex: 1, fontFamily: fonts.regular, fontSize: 15, color: colors.text, height: 44 },
  group: { backgroundColor: colors.surface, borderRadius: 18, borderWidth: StyleSheet.hairlineWidth, borderColor: colors.border, paddingHorizontal: 14, paddingBottom: 2 },
  groupHead: { flexDirection: 'row', alignItems: 'center', paddingTop: 12, paddingBottom: 8 },
  groupTitle: { fontFamily: fonts.bold, fontSize: 14.5, color: colors.text },
  groupCount: { marginLeft: 'auto', fontFamily: fonts.regular, fontSize: 12.5, color: colors.muted },
  row: { flexDirection: 'row', alignItems: 'center', gap: space[3], paddingVertical: 11, borderTopWidth: 1, borderTopColor: colors.border },
  icon: { width: 36, height: 36, borderRadius: 11, alignItems: 'center', justifyContent: 'center' },
  title: { fontFamily: fonts.semibold, fontSize: 15, color: colors.text },
  time: { color: colors.brandStrong, fontVariant: ['tabular-nums'] },
  sub: { fontFamily: fonts.regular, fontSize: 12, color: colors.muted },
});
