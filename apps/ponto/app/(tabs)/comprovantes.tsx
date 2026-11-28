import { router } from 'expo-router';
import { useAuth } from '../../src/auth/AuthContext';
import { dmy, hm } from '../../src/lib/clock';
import { useResource } from '../../src/lib/useResource';
import { colors } from '../../src/theme';
import { Empty, ErrorBox, IconRow, Loading, Screen } from '../../src/ui/kit';

/** Comprovantes das marcações mais recentes (até 60), com o NSR e o código de conferência. */
export default function Comprovantes() {
  const { api } = useAuth();
  const { data, error, loading, refreshing, reload } = useResource(() => api.receipts(), []);
  return (
    <Screen title="Comprovantes" tab refreshing={refreshing} onRefresh={reload}>
      {error ? <ErrorBox error={error} onRetry={reload} /> : null}
      {!data && loading ? <Loading /> : null}
      {data && data.length === 0 ? <Empty text="Nenhuma marcação ainda." /> : null}
      {data?.map((r) => (
        <IconRow
          key={r.id}
          icon={r.method === 'qr' ? 'qr-code-outline' : r.method === 'adjustment' ? 'create-outline' : 'finger-print'}
          tint={colors.brandStrong}
          bg={colors.accentSoft}
          title={`${dmy(r.punched_at)} às ${hm(r.punched_at)}`}
          subtitle={`${r.place ?? '—'} · NSR ${r.nsr}`}
          onPress={() => router.push({ pathname: '/comprovante', params: { data: JSON.stringify(r) } })}
        />
      ))}
    </Screen>
  );
}
