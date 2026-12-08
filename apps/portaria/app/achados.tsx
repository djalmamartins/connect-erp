import { useState } from 'react';
import { StyleSheet, Text, TextInput, View, Pressable } from 'react-native';
import { ApiError } from '../src/api/client';
import type { LostItem } from '../src/api/portaria';
import { useAuth, useGuard } from '../src/auth/AuthContext';
import { date } from '../src/lib/format';
import { usePortaria } from '../src/lib/usePortaria';
import { colors, fonts, radius, space } from '../src/theme';
import { dialog } from '../src/ui/Dialog';
import { ListCard, ListRow, MainButton, Segmented, Sheet, SheetCancel, UnitTile } from '../src/ui/blocks';
import { Empty, ErrorBox, Field, Loading, Screen } from '../src/ui/kit';
import Ionicons from '@expo/vector-icons/Ionicons';

/**
 * Achados e perdidos da portaria: o que foi achado, onde, e a quem foi devolvido. Os mesmos registros da tela do ERP.
 * Visual de 07/12 (ADR 0795): "Achou alguma coisa?" compacto, segmento Na portaria / Devolvidos e devolução numa folha.
 */
export default function LostFound() {
  const { api } = useAuth();
  const guard = useGuard();
  const list = usePortaria((a) => a.lostFound());
  const [item, setItem] = useState('');
  const [location, setLocation] = useState('');
  const [tab, setTab] = useState<'kept' | 'returned'>('kept');
  const [open, setOpen] = useState<LostItem | null>(null);
  const [to, setTo] = useState('');
  const [busy, setBusy] = useState(false);
  const kept = (list.data ?? []).filter((l) => l.status === 'active');
  const returned = (list.data ?? []).filter((l) => l.status !== 'active');
  const shown = tab === 'kept' ? kept : returned;

  async function act(action: () => Promise<unknown>, done: string) {
    setBusy(true);
    try {
      await guard(action);
      dialog.toast(done);
      await list.reload();
      return true;
    } catch (e) {
      await dialog.notice({ title: 'Não deu certo', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
      return false;
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen back title="Achados e perdidos" subtitle={list.data ? `${kept.length} ${kept.length === 1 ? 'guardado' : 'guardados'} na portaria` : undefined} refreshing={list.refreshing} onRefresh={list.reload}>
      <View style={styles.found}>
        <View style={styles.foundHead}>
          <Ionicons name="add-circle" size={20} color={colors.brand} />
          <Text style={styles.foundTitle}>Achou alguma coisa?</Text>
        </View>
        <View style={styles.inputs}>
          <TextInput value={item} onChangeText={setItem} placeholder="O que foi achado" placeholderTextColor={colors.faint} accessibilityLabel="O que foi achado" style={[styles.input, { flex: 1.4 }]} />
          <TextInput value={location} onChangeText={setLocation} placeholder="Onde" placeholderTextColor={colors.faint} accessibilityLabel="Onde (opcional)" style={[styles.input, { flex: 1 }]} />
        </View>
        <MainButton
          title="Guardar na portaria"
          busy={busy && !open}
          disabled={item.trim().length < 2}
          onPress={async () => {
            if (await act(() => api.found({ item: item.trim(), location: location.trim() || null }), 'Registrado')) {
              setItem('');
              setLocation('');
            }
          }}
        />
      </View>
      <Segmented
        value={tab}
        onChange={setTab}
        options={[
          { value: 'kept', label: 'Na portaria', count: list.data ? kept.length : undefined },
          { value: 'returned', label: 'Devolvidos', count: list.data ? returned.length : undefined },
        ]}
      />
      {list.loading ? <Loading /> : list.error ? <ErrorBox error={list.error} onRetry={list.reload} /> : !shown.length ? (
        <Empty text={tab === 'kept' ? 'Nada guardado na portaria.' : 'Nada devolvido ainda.'} />
      ) : (
        <ListCard>
          {shown.map((l) => (
            <ListRow
              key={l.id}
              left={<UnitTile icon={tab === 'kept' ? 'archive-outline' : 'checkmark-done'} tone={tab === 'kept' ? 'brand' : 'success'} />}
              title={l.item}
              subtitle={[l.location, `achado em ${date(l.found_on).slice(0, 5)}`, l.returned_to ? `devolvido a ${l.returned_to}` : null].filter(Boolean).join(' · ')}
              right={
                tab === 'kept' ? (
                  <Pressable onPress={() => { setOpen(l); setTo(''); }} accessibilityRole="button" accessibilityLabel={`Devolver ${l.item}`} style={({ pressed }) => [styles.give, pressed && { opacity: 0.7 }]}>
                    <Text style={styles.giveText}>Devolver</Text>
                  </Pressable>
                ) : null
              }
            />
          ))}
        </ListCard>
      )}
      <Sheet visible={!!open} onClose={() => setOpen(null)}>
        {open ? (
          <>
            <View style={styles.sheetHead}>
              <UnitTile icon="archive-outline" size={52} />
              <View style={{ flex: 1 }}>
                <Text style={styles.sheetTitle}>{open.item}</Text>
                <Text style={styles.sheetSub}>{[open.location, `achado em ${date(open.found_on)}`].filter(Boolean).join(' · ')}</Text>
              </View>
            </View>
            <Field label="Devolvido a" value={to} onChangeText={setTo} placeholder="Nome e unidade" autoCapitalize="words" autoFocus />
            <MainButton
              icon="checkmark-done"
              title="Registrar devolução"
              busy={busy}
              disabled={to.trim().length < 2}
              onPress={async () => {
                if (await act(() => api.giveBack(open.id, to.trim()), 'Devolução registrada')) setOpen(null);
              }}
            />
            <SheetCancel onPress={() => setOpen(null)} />
          </>
        ) : null}
      </Sheet>
    </Screen>
  );
}

const styles = StyleSheet.create({
  found: { backgroundColor: colors.surface, borderRadius: 18, borderWidth: StyleSheet.hairlineWidth, borderColor: colors.border, padding: space[4], gap: space[3] },
  foundHead: { flexDirection: 'row', alignItems: 'center', gap: space[2] },
  foundTitle: { fontFamily: fonts.bold, fontSize: 15.5, color: colors.text },
  inputs: { flexDirection: 'row', gap: space[2] },
  input: { minHeight: 48, borderRadius: radius.md, borderWidth: 1, borderColor: colors.border, paddingHorizontal: space[3], fontFamily: fonts.regular, fontSize: 15, color: colors.text, minWidth: 0 },
  give: { height: 36, paddingHorizontal: 12, borderRadius: 12, borderWidth: 1.5, borderColor: colors.accentLine, justifyContent: 'center' },
  giveText: { fontFamily: fonts.semibold, fontSize: 13.5, color: colors.brandStrong },
  sheetHead: { flexDirection: 'row', alignItems: 'center', gap: space[3] },
  sheetTitle: { fontFamily: fonts.bold, fontSize: 20, color: colors.text },
  sheetSub: { fontFamily: fonts.regular, fontSize: 13.5, color: colors.muted, marginTop: 2 },
});
