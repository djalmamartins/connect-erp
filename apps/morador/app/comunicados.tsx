import { useState } from 'react';
import { View } from 'react-native';
import { ApiError } from '../src/api/client';
import { useAuth } from '../src/auth/AuthContext';
import { date } from '../src/lib/format';
import { openProtectedFile } from '../src/lib/openFile';
import { useResource } from '../src/lib/useResource';
import { Body, Button, Card, CardTitle, Empty, ErrorBox, Loading, Screen } from '../src/ui/kit';
import { dialog } from '../src/ui/Dialog';

/** Comunicados do condomínio, com os anexos e a folha em PDF timbrado (ADR 0735). */
export default function Comunicados() {
  const { api, client, residentId } = useAuth();
  const res = useResource(() => api.announcements(), [residentId]);
  const [opening, setOpening] = useState<string | null>(null);

  async function open(key: string, url: string, name: string, mime: string) {
    if (opening !== null) return;
    setOpening(key);
    try {
      await openProtectedFile(url, client.authHeaders(), name, mime);
    } catch (e) {
      void dialog.notice({ title: 'Não deu para abrir o arquivo', message: e instanceof ApiError ? e.message : 'Tente de novo em instantes.', tone: 'error' });
    } finally {
      setOpening(null);
    }
  }

  return (
    <Screen title="Comunicados" back refreshing={res.refreshing} onRefresh={res.reload}>
      {res.loading ? <Loading /> : null}
      {res.error ? <ErrorBox error={res.error} onRetry={res.reload} /> : null}
      {res.data && res.data.length === 0 ? <Empty text="Nenhum comunicado por enquanto." /> : null}
      {res.data?.map((a) => (
        <Card key={a.id}>
          <CardTitle>{a.subject}</CardTitle>
          <Body muted>{date(a.published_at)}</Body>
          {a.body ? <Body>{a.body}</Body> : null}
          <View style={{ gap: 8, marginTop: 8 }}>
            {(a.attachments ?? []).map((f) => (
              <Button key={f.id} variant="secondary" title={f.name} busy={opening === `${a.id}:${f.id}`}
                onPress={() => open(`${a.id}:${f.id}`, api.announcementFileUrl(a.id, f.id), f.name, f.mime)} />
            ))}
            <Button variant="secondary" title="Ver em PDF" busy={opening === `${a.id}:pdf`}
              onPress={() => open(`${a.id}:pdf`, api.announcementPdfUrl(a.id), 'comunicado.pdf', 'application/pdf')} />
          </View>
        </Card>
      ))}
    </Screen>
  );
}
