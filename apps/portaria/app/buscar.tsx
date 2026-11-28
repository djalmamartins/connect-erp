import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { ApiError } from '../src/api/client';
import type { UnitOption } from '../src/api/portaria';
import { useAuth, useGuard } from '../src/auth/AuthContext';
import { Empty, ErrorBox, Field, IconRow, Loading, Screen } from '../src/ui/kit';

/** Procura a unidade (número, bloco ou nome do morador) antes de registrar a visita ou a encomenda. */
export default function SearchUnit() {
  const { para } = useLocalSearchParams<{ para?: string }>();
  const mode = para === 'encomenda' ? 'encomenda' : 'visita';
  const { api } = useAuth();
  const guard = useGuard();
  const [q, setQ] = useState('');
  const [items, setItems] = useState<UnitOption[] | null>(null);
  const [error, setError] = useState<ApiError | null>(null);
  const [loading, setLoading] = useState(true);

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
    <Screen back="close" title={mode === 'encomenda' ? 'Encomenda para qual unidade?' : 'Visita para qual unidade?'}>
      <Field label="Unidade ou morador" value={q} onChangeText={setQ} placeholder="Ex.: 101, Bloco B, Ana" autoFocus autoCorrect={false} returnKeyType="search" />
      {loading && !items ? <Loading /> : error ? <ErrorBox error={error} /> : !items?.length ? <Empty text="Nenhuma unidade encontrada." /> : items.map((u) => (
        <IconRow key={u.id} icon="home" title={u.label} onPress={() => router.replace(`/unidade/${u.id}?para=${mode}`)} />
      ))}
    </Screen>
  );
}
