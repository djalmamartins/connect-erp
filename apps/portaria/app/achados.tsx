import { useState } from 'react';
import { View } from 'react-native';
import { ApiError } from '../src/api/client';
import { useAuth, useGuard } from '../src/auth/AuthContext';
import { date } from '../src/lib/format';
import { usePortaria } from '../src/lib/usePortaria';
import { colors, space } from '../src/theme';
import { dialog } from '../src/ui/Dialog';
import { Body, Button, Card, CardTitle, Empty, ErrorBox, Field, IconRow, Loading, Screen } from '../src/ui/kit';

/** Achados e perdidos da portaria: o que foi achado, onde, e a quem foi devolvido. Os mesmos registros da tela do ERP. */
export default function LostFound() {
  const { api } = useAuth();
  const guard = useGuard();
  const list = usePortaria((a) => a.lostFound());
  const [item, setItem] = useState('');
  const [location, setLocation] = useState('');
  const [open, setOpen] = useState<number | null>(null);
  const [to, setTo] = useState('');
  const [busy, setBusy] = useState(false);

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
    <Screen back title="Achados e perdidos" refreshing={list.refreshing} onRefresh={list.reload}>
      <Card>
        <CardTitle>Achou alguma coisa?</CardTitle>
        <Field label="O que foi achado" value={item} onChangeText={setItem} placeholder="Ex.: chave com chaveiro azul" />
        <Field label="Onde (opcional)" value={location} onChangeText={setLocation} placeholder="Ex.: salão de festas" />
        <Button
          title="Guardar na portaria"
          busy={busy}
          disabled={item.trim().length < 2}
          onPress={async () => {
            if (await act(() => api.found({ item, location: location || null }), 'Registrado')) {
              setItem('');
              setLocation('');
            }
          }}
        />
      </Card>
      {list.loading ? <Loading /> : list.error ? <ErrorBox error={list.error} onRetry={list.reload} /> : !list.data?.length ? <Empty text="Nada guardado na portaria." /> : list.data.map((l) => {
        const kept = l.status === 'active';
        return (
          <IconRow
            key={l.id}
            icon={kept ? 'archive' : 'checkmark-done'}
            tint={kept ? colors.brandStrong : colors.success}
            bg={kept ? colors.brandSoft : colors.successSoft}
            title={l.item}
            subtitle={`${l.location ? `${l.location} · ` : ''}achado em ${date(l.found_on)}${l.returned_to ? ` · devolvido a ${l.returned_to}` : ''}`}
            onPress={kept ? () => { setOpen(open === l.id ? null : l.id); setTo(''); } : undefined}
            right={kept ? undefined : <Body muted>Devolvido</Body>}
          >
            {open === l.id ? (
              <View style={{ gap: space[3], marginTop: space[2] }}>
                <Field label="Devolvido a" value={to} onChangeText={setTo} placeholder="Nome e unidade" />
                <Button title="Registrar devolução" busy={busy} disabled={to.trim().length < 2} onPress={async () => { if (await act(() => api.giveBack(l.id, to), 'Devolução registrada')) setOpen(null); }} />
              </View>
            ) : null}
          </IconRow>
        );
      })}
    </Screen>
  );
}
