import Ionicons from '@expo/vector-icons/Ionicons';
import { router, useLocalSearchParams } from 'expo-router';
import { Pressable, Share, StyleSheet, Text, View } from 'react-native';
import type { Receipt } from '../src/api/ponto';
import { receiptText } from '../src/lib/visual';
import { colors, fonts, radius, space } from '../src/theme';
import { Body, Button, Screen } from '../src/ui/kit';
import { ReceiptCard } from '../src/ui/ReceiptCard';

/**
 * Comprovante logo depois de bater o ponto (novo=1) ou aberto da lista (ADR 0798): check verde, "Saída registrada" e
 * o cartão do comprovante. Compartilhar manda o texto do comprovante pelo menu do celular (WhatsApp, e-mail).
 */
export default function Comprovante() {
  const { data, novo, tipo } = useLocalSearchParams<{ data?: string; novo?: string; tipo?: string }>();
  let receipt: Receipt | null = null;
  try {
    receipt = data ? (JSON.parse(data) as Receipt) : null;
  } catch {
    receipt = null;
  }
  const kind = tipo === 'Entrada' || tipo === 'Saída' ? tipo : undefined;
  const fresh = novo === '1';

  async function share() {
    if (!receipt) return;
    try {
      await Share.share({ message: receiptText(receipt, kind) });
    } catch {
      // A pessoa fechou o menu.
    }
  }

  return (
    <Screen title={fresh ? undefined : 'Comprovante'} back="close">
      {fresh ? (
        <View style={styles.ok} accessibilityLiveRegion="polite">
          <View style={styles.okIcon}>
            <Ionicons name="checkmark" size={40} color={colors.success} />
          </View>
          <Text style={styles.okTitle}>{receipt?.repeated ? 'Já estava registrada' : `${kind ?? 'Marcação'} registrada`}</Text>
          <Text style={styles.okText}>{receipt?.repeated ? 'Esta marcação já tinha chegado ao ERP.' : 'Já está no ERP, com a hora do servidor.'}</Text>
        </View>
      ) : null}
      {receipt ? <ReceiptCard receipt={receipt} kind={kind} /> : <Body muted>Comprovante não encontrado.</Body>}
      <Text style={styles.note}>O código mostra que a marcação não foi mudada depois. Todos ficam em Comprovantes.</Text>
      <View style={styles.actions}>
        {receipt ? (
          <Pressable onPress={() => void share()} accessibilityRole="button" style={({ pressed }) => [styles.share, pressed && { opacity: 0.75 }]}>
            <Ionicons name="share-outline" size={18} color={colors.brand} />
            <Text style={styles.shareText}>Compartilhar</Text>
          </Pressable>
        ) : null}
        <View style={{ flex: 1 }}>
          <Button title={fresh ? 'Pronto' : 'Fechar'} onPress={() => router.back()} />
        </View>
      </View>
    </Screen>
  );
}

const styles = StyleSheet.create({
  ok: { alignItems: 'center', gap: 4, marginTop: -space[2], marginBottom: space[2] },
  okIcon: { width: 72, height: 72, borderRadius: 36, backgroundColor: colors.successSoft, alignItems: 'center', justifyContent: 'center', marginBottom: space[2] },
  okTitle: { fontFamily: fonts.bold, fontSize: 24, color: colors.text },
  okText: { fontFamily: fonts.regular, fontSize: 13.5, color: colors.muted },
  note: { fontFamily: fonts.regular, fontSize: 12, lineHeight: 17, color: colors.muted, textAlign: 'center', marginHorizontal: space[2] },
  actions: { flexDirection: 'row', gap: 10, marginTop: space[2] },
  share: {
    flex: 1,
    minHeight: 44,
    borderRadius: radius.md,
    borderWidth: 1.5,
    borderColor: colors.border,
    backgroundColor: colors.surface,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
  },
  shareText: { fontFamily: fonts.semibold, fontSize: 15, color: colors.brand },
});
