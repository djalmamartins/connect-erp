import Ionicons from '@expo/vector-icons/Ionicons';
import { router } from 'expo-router';
import { useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { ApiError } from '../src/api/client';
import type { NewOccurrence } from '../src/api/portaria';
import { useAuth, useGuard } from '../src/auth/AuthContext';
import { OCCURRENCE_TOPICS } from '../src/lib/portaria';
import { colors, fonts, space } from '../src/theme';
import { dialog } from '../src/ui/Dialog';
import { FieldLabel, MainButton, Pill, Segmented, Tag } from '../src/ui/blocks';
import { Field, Screen } from '../src/ui/kit';

/**
 * Ocorrência da portaria: vira chamado OCO do Help Desk na hora (ADR 0305), com o nome do porteiro.
 * Visual de 07/12 (ADR 0795): assuntos prontos em botões, urgência com cor e o botão fixo no pé.
 */
export default function Report() {
  const { api } = useAuth();
  const guard = useGuard();
  const [topic, setTopic] = useState<string | null>(null);
  const [subject, setSubject] = useState('');
  const [description, setDescription] = useState('');
  const [priority, setPriority] = useState<NewOccurrence['priority']>('media');
  const [busy, setBusy] = useState(false);

  function choose(label: string) {
    // Assunto pronto: preenche o começo do assunto, se o porteiro ainda não escreveu outro.
    const prefill = label === 'Outro' ? '' : label;
    if (!subject.trim() || OCCURRENCE_TOPICS.some((t) => t.label === subject.trim())) setSubject(prefill);
    setTopic(label);
  }

  async function submit() {
    setBusy(true);
    try {
      const r = await guard(() => api.report({ subject: subject.trim(), description: description.trim(), priority }));
      await dialog.notice({ title: 'Ocorrência registrada', message: `Protocolo ${r.protocol}. A administração recebe como chamado.`, tone: 'success' });
      router.back();
    } catch (e) {
      await dialog.notice({ title: 'Não deu certo', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen
      back="close"
      right={<Tag icon="chatbubbles-outline" text="Vira chamado da administração" tone="brand" />}
      title="Registrar ocorrência"
      footer={<MainButton icon="send" title="Registrar e abrir chamado" onPress={submit} busy={busy} disabled={subject.trim().length < 4 || description.trim().length < 10} />}
    >
      <View style={styles.form}>
        <FieldLabel>Sobre o quê?</FieldLabel>
        <View style={styles.wrap}>
          {OCCURRENCE_TOPICS.map((t) => (
            <Pill key={t.label} label={t.label} icon={t.icon} size="sm" variant={topic === t.label ? 'solid' : 'outline'} onPress={() => choose(t.label)} />
          ))}
        </View>
        <Field label="Assunto" value={subject} onChangeText={setSubject} placeholder="Ex.: barulho no 302, portão quebrado" maxLength={160} />
        <Field label="O que aconteceu" value={description} onChangeText={setDescription} multiline maxLength={4000} placeholder="Conte com hora, lugar e quem estava." />
        <FieldLabel>Urgência</FieldLabel>
        <Segmented
          value={priority}
          onChange={setPriority}
          options={[
            { value: 'baixa', label: 'Baixa', dot: colors.success },
            { value: 'media', label: 'Média', dot: colors.gold },
            { value: 'alta', label: 'Alta', dot: colors.danger },
          ]}
        />
        <View style={styles.note}>
          <Ionicons name="shield-checkmark-outline" size={15} color={colors.muted} />
          <Text style={styles.noteText}>Não escreva dados de saúde nem documentos de pessoas: o chamado é lido pela administração.</Text>
        </View>
      </View>
    </Screen>
  );
}

const styles = StyleSheet.create({
  form: { gap: space[3], width: '100%', maxWidth: 680 },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: space[2] },
  note: { flexDirection: 'row', gap: space[2], alignItems: 'flex-start' },
  noteText: { flex: 1, fontFamily: fonts.regular, fontSize: 12.5, lineHeight: 18, color: colors.muted },
});
