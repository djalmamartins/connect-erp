import { router } from 'expo-router';
import { useState } from 'react';
import { ApiError } from '../src/api/client';
import type { NewOccurrence } from '../src/api/portaria';
import { useAuth, useGuard } from '../src/auth/AuthContext';
import { dialog } from '../src/ui/Dialog';
import { Body, Button, Card, Choice, Field, Screen } from '../src/ui/kit';

/** Ocorrência da portaria: vira chamado OCO do Help Desk na hora (ADR 0305), com o nome do porteiro. */
export default function Report() {
  const { api } = useAuth();
  const guard = useGuard();
  const [subject, setSubject] = useState('');
  const [description, setDescription] = useState('');
  const [priority, setPriority] = useState<NewOccurrence['priority']>('media');
  const [busy, setBusy] = useState(false);

  async function submit() {
    setBusy(true);
    try {
      const r = await guard(() => api.report({ subject, description, priority }));
      await dialog.notice({ title: 'Ocorrência registrada', message: `Protocolo ${r.protocol}. A administração recebe como chamado.`, tone: 'success' });
      router.back();
    } catch (e) {
      await dialog.notice({ title: 'Não deu certo', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen back="close" title="Registrar ocorrência">
      <Card>
        <Field label="Assunto" value={subject} onChangeText={setSubject} placeholder="Ex.: barulho no 302, portão quebrado" maxLength={160} />
        <Field label="O que aconteceu" value={description} onChangeText={setDescription} multiline maxLength={4000} placeholder="Conte com hora, lugar e quem estava." />
        <Choice
          label="Urgência"
          value={priority}
          onChange={setPriority}
          options={[
            { value: 'baixa', label: 'Baixa' },
            { value: 'media', label: 'Média' },
            { value: 'alta', label: 'Alta' },
          ]}
        />
        <Button title="Registrar e abrir chamado" onPress={submit} busy={busy} disabled={subject.trim().length < 4 || description.trim().length < 10} />
      </Card>
      <Body muted>Não escreva dados de saúde nem documentos de pessoas: o chamado é lido pela administração.</Body>
    </Screen>
  );
}
