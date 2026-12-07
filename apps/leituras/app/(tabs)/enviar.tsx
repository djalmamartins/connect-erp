import { router, type Href } from 'expo-router';
import { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { useWork } from '../../src/lib/WorkContext';
import { formatReading, KIND_LABEL, parseReading } from '../../src/lib/reading';
import { count } from '../../src/lib/format';
import { colors, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Body, Button, Empty, IconRow, Screen } from '../../src/ui/kit';
import { Tag } from '../../src/ui/parts';

/**
 * Enviar: as leituras guardadas no celular que ainda não chegaram ao ERP (sem internet na hora, ou recusadas).
 * Cada leitura conferida já tenta ir na hora; aqui fica só o que sobrou.
 */
export default function Enviar() {
  const work = useWork();
  const [sending, setSending] = useState(false);
  const items = work.queue.items;
  const failed = items.filter((i) => i.error);

  async function sendAll() {
    setSending(true);
    try {
      const summary = await work.sendAll(null);
      router.push({ pathname: '/enviado', params: summary } as unknown as Href);
    } finally {
      setSending(false);
    }
  }

  async function act(key: string, meterId: number, hasError: boolean) {
    const choice = await dialog.choose({
      title: 'O que fazer com esta leitura?',
      options: [
        { label: hasError ? 'Corrigir a leitura' : 'Abrir a leitura', icon: 'create' },
        { label: 'Apagar do celular', icon: 'trash', danger: true },
      ],
    });
    if (choice === 0) router.push(`/leitura/${meterId}` as Href);
    if (choice === 1 && (await dialog.confirm({ title: 'Apagar esta leitura?', message: 'Ela ainda não chegou ao ERP. A foto também é apagada.', confirm: 'Apagar', undo: false }))) {
      work.discard(key);
    }
  }

  return (
    <Screen title="Enviar" subtitle={items.length > 0 ? `${items.length === 1 ? '1 leitura guardada' : `${items.length} leituras guardadas`} no celular` : undefined} tab>
      {items.length === 0 ? <Empty text="Tudo enviado. As leituras conferidas vão sozinhas para o ERP." /> : null}
      {failed.length > 0 ? (
        <Body muted style={styles.note}>
          {failed.length === 1 ? '1 leitura voltou' : `${failed.length} leituras voltaram`} do ERP com um aviso. Toque para corrigir ou apagar.
        </Body>
      ) : null}
      {items.map((i) => (
        <IconRow
          key={i.key}
          icon={i.error ? 'alert-circle' : 'cloud-upload'}
          tint={i.error ? colors.danger : colors.info}
          bg={i.error ? colors.dangerSoft : colors.infoSoft}
          title={`${i.unitLabel} · ${KIND_LABEL[i.kind]}`}
          subtitle={i.error ?? `${i.condominium.name} · ${formatReading(parseReading(i.input.reading))} (${formatReading(i.consumption)} de consumo)${i.photoUri ? ' · com foto' : ''}`}
          onPress={() => void act(i.key, i.input.meter_id, !!i.error)}
          right={i.flagged ? <Tag text="fora do normal" tone="warning" /> : undefined}
        />
      ))}
      {items.length > 0 ? (
        <View style={{ gap: space[3] }}>
          <Button title={`Enviar ${count(items.length, 'leitura', 'leituras')} ao ERP`} onPress={() => void sendAll()} busy={sending} />
          <Body muted style={styles.note}>Sem internet, as leituras continuam guardadas e vão quando a conexão voltar.</Body>
        </View>
      ) : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  note: { fontSize: 13, lineHeight: 19 },
});
