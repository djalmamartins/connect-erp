import { router, useLocalSearchParams } from 'expo-router';
import { StyleSheet, Text, View } from 'react-native';
import type { Receipt } from '../src/api/ponto';
import { colors, fonts, space } from '../src/theme';
import { Body, Button, Screen } from '../src/ui/kit';
import { ReceiptCard } from '../src/ui/ReceiptCard';

/** Comprovante logo depois de bater o ponto (novo=1) ou aberto da lista. */
export default function Comprovante() {
  const { data, novo } = useLocalSearchParams<{ data?: string; novo?: string }>();
  let receipt: Receipt | null = null;
  try {
    receipt = data ? (JSON.parse(data) as Receipt) : null;
  } catch {
    receipt = null;
  }
  return (
    <Screen title={novo === '1' ? 'Ponto registrado' : 'Comprovante'} back="close">
      {novo === '1' ? (
        <View style={styles.ok}>
          <Text style={styles.okText}>{receipt?.repeated ? 'Esta marcação já estava registrada.' : 'Pronto. A marcação já está no ERP.'}</Text>
        </View>
      ) : null}
      {receipt ? <ReceiptCard receipt={receipt} /> : <Body muted>Comprovante não encontrado.</Body>}
      <Body muted style={styles.note}>O código confere que a marcação não foi alterada depois. Todos os comprovantes ficam na aba Comprovantes.</Body>
      <Button title="Fechar" onPress={() => router.back()} />
    </Screen>
  );
}

const styles = StyleSheet.create({
  ok: { backgroundColor: colors.successSoft, borderRadius: 12, padding: space[4] },
  okText: { fontFamily: fonts.semibold, fontSize: 15, color: colors.success },
  note: { fontSize: 13, lineHeight: 19 },
});
