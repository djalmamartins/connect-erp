import Ionicons from '@expo/vector-icons/Ionicons';
import { useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import type { TicketStatus } from '../../src/api/sac';
import { storage } from '../../src/auth/storage';
import { pushRecent, searchReady, sortQueue, STATUS_FILTERS, STATUS_LABELS } from '../../src/lib/tickets';
import { usePagedTickets } from '../../src/lib/usePagedTickets';
import { useAuth } from '../../src/auth/AuthContext';
import { colors, fonts, radius, space } from '../../src/theme';
import { Empty, ErrorBox, Loading, Screen } from '../../src/ui/kit';
import { LoadMore } from '../../src/ui/LoadMore';
import { TicketRow } from '../../src/ui/TicketRow';

/** Cor do texto de cada situação nos botões do filtro (ADR 0796). */
const STATUS_INK: Record<TicketStatus, string> = { open: colors.info, in_progress: colors.warning, waiting_customer: colors.info, resolved: colors.success, closed: colors.muted };

/**
 * Busca em todos os chamados do escopo (abertos e fechados) por assunto ou protocolo SAC/OCO.
 * A situação filtra a busca; escolhida sem texto, lista todos daquela situação. Visual da ADR 0796: mesma linha da
 * Fila com a palavra buscada marcada, quantos achou e as últimas buscas guardadas neste celular.
 */
export default function Buscar() {
  const { api } = useAuth();
  const [q, setQ] = useState('');
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState<TicketStatus | ''>('');
  const [recent, setRecent] = useState<string[]>([]);
  const ready = searchReady(search, status);
  const list = usePagedTickets((before) => (ready ? api.tickets('all', search, 0, before, status) : null), [search, status]);
  const tickets = list.tickets ? sortQueue(list.tickets) : [];

  useEffect(() => {
    void storage.getRecentSearches().then(setRecent);
  }, []);

  function run(text: string) {
    const value = text.trim();
    setQ(value);
    setSearch(value);
    const next = pushRecent(recent, value);
    if (next !== recent) {
      setRecent(next);
      void storage.setRecentSearches(next);
    }
  }

  const count = tickets.length;
  const countText = search
    ? `${count}${list.hasMore ? '+' : ''} chamado${count === 1 ? '' : 's'} com “${search}”`
    : `${count}${list.hasMore ? '+' : ''} chamado${count === 1 ? '' : 's'} ${status ? STATUS_LABELS[status as TicketStatus].toLowerCase() : ''}`;

  return (
    <Screen title="Buscar" tab refreshing={list.refreshing} onRefresh={ready ? list.reload : undefined}>
      <View style={[styles.search, q !== '' && styles.searchOn]}>
        <Ionicons name="search" size={18} color={q ? colors.accent : colors.faint} />
        <TextInput
          value={q}
          onChangeText={setQ}
          onSubmitEditing={() => run(q)}
          placeholder="Assunto ou protocolo (SAC, OCO)"
          placeholderTextColor={colors.faint}
          returnKeyType="search"
          style={styles.input}
          accessibilityLabel="Buscar chamado"
          autoFocus
        />
        {q ? (
          <Pressable onPress={() => { setQ(''); setSearch(''); }} accessibilityLabel="Limpar busca" hitSlop={8}>
            <Ionicons name="close-circle" size={18} color={colors.faint} />
          </Pressable>
        ) : null}
      </View>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chips} accessibilityLabel="Filtrar por situação">
        {([''] as (TicketStatus | '')[]).concat(STATUS_FILTERS).map((value) => {
          const on = value === status;
          return (
            <Pressable key={value || 'all'} onPress={() => setStatus(value)} accessibilityRole="button" accessibilityState={{ selected: on }} style={[styles.chip, on && styles.chipOn]}>
              <Text style={[styles.chipText, value ? { color: STATUS_INK[value] } : null, on && styles.chipTextOn]}>{value ? STATUS_LABELS[value] : 'Todas'}</Text>
            </Pressable>
          );
        })}
      </ScrollView>
      {!ready ? (
        recent.length > 0 ? (
          <View style={{ gap: space[2] }}>
            <View style={styles.secRow}>
              <Ionicons name="time-outline" size={13} color={colors.muted} />
              <Text style={styles.sec}>Buscas recentes</Text>
            </View>
            <View style={styles.recent}>
              {recent.map((r) => (
                <Pressable key={r} onPress={() => run(r)} accessibilityRole="button" accessibilityLabel={`Buscar ${r} de novo`} style={styles.recentChip}>
                  <Text style={styles.recentText}>{r}</Text>
                </Pressable>
              ))}
            </View>
          </View>
        ) : (
          <Empty text="Digite pelo menos 2 letras do assunto ou o protocolo e toque em Buscar, ou escolha uma situação." />
        )
      ) : list.loading ? (
        <Loading />
      ) : list.error ? (
        <ErrorBox error={list.error} onRetry={list.reload} />
      ) : tickets.length === 0 ? (
        <Empty text="Nenhum chamado encontrado." />
      ) : (
        <>
          <Text style={styles.count}>{countText}</Text>
          {tickets.map((t) => (
            <TicketRow key={t.id} ticket={t} highlight={search} />
          ))}
          <LoadMore hasMore={list.hasMore} busy={list.loadingMore} error={list.moreError} onPress={() => void list.loadMore()} />
        </>
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  search: { flexDirection: 'row', alignItems: 'center', gap: space[2], backgroundColor: colors.surface, borderRadius: radius.lg, borderWidth: 1, borderColor: colors.border, paddingHorizontal: space[3], height: 48 },
  searchOn: { borderColor: colors.accent, borderWidth: 1.5 },
  chips: { gap: space[2], paddingRight: space[2] },
  chip: { height: 32, paddingHorizontal: space[3], borderRadius: 16, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  chipOn: { backgroundColor: colors.sidebar, borderColor: colors.sidebar },
  chipText: { fontFamily: fonts.semibold, fontSize: 13, color: colors.muted },
  chipTextOn: { color: colors.onDark },
  input: { flex: 1, fontFamily: fonts.regular, fontSize: 15, color: colors.text },
  count: { fontFamily: fonts.regular, fontSize: 13, color: colors.muted, marginHorizontal: 2 },
  secRow: { flexDirection: 'row', alignItems: 'center', gap: 6, marginTop: space[2] },
  sec: { fontFamily: fonts.bold, fontSize: 12, letterSpacing: 0.8, textTransform: 'uppercase', color: colors.muted },
  recent: { flexDirection: 'row', flexWrap: 'wrap', gap: space[2] },
  recentChip: { borderRadius: 999, backgroundColor: colors.surfaceMuted, paddingHorizontal: 12, paddingVertical: 7 },
  recentText: { fontFamily: fonts.regular, fontSize: 13.5, color: colors.info },
});
