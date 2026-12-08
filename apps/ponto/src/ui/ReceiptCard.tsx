import Ionicons from '@expo/vector-icons/Ionicons';
import { Platform, StyleSheet, Text, View } from 'react-native';
import type { Receipt } from '../api/ponto';
import { hm, meters } from '../lib/clock';
import { shortDay } from '../lib/visual';
import { colors, fonts, space } from '../theme';

/**
 * Comprovante da marcação (Portaria 671): empregador com CNPJ e endereço, local, pessoa com CPF, data e hora, NSR e o
 * código de conferência. Visual da ADR 0798: hora grande, aro dourado e o código numa caixa à parte.
 */
export function ReceiptCard({ receipt, kind }: { receipt: Receipt; kind?: string }) {
  const method = receipt.method === 'qr' ? 'QR da portaria' : receipt.method === 'adjustment' ? 'ajuste aprovado' : 'GPS';
  const where = `${receipt.place ?? '—'} · ${method}${receipt.distance_m != null ? ` a ${meters(receipt.distance_m)}` : ''}${receipt.offline ? ' · sem internet' : ''}`;
  return (
    <View style={styles.card}>
      <View style={styles.head}>
        <Text style={styles.time}>{hm(receipt.punched_at)}</Text>
        <View style={{ flex: 1, paddingBottom: 4 }}>
          <Text style={styles.date}>{shortDay(receipt.punched_at)}/{receipt.punched_at.slice(0, 4)}</Text>
          <Text style={styles.nsr}>
            NSR {receipt.nsr}
            {kind ? ` · ${kind}` : ''}
          </Text>
        </View>
        <View style={styles.pin}>
          <Ionicons name={receipt.method === 'qr' ? 'qr-code' : receipt.method === 'adjustment' ? 'create' : 'location'} size={17} color={colors.goldStrong} />
        </View>
      </View>
      <Line label="Local" value={where} />
      <Line label="Pessoa" value={`${receipt.worker.name} · CPF ${receipt.worker.document_masked}`} />
      <Line label="Empregador" value={`${receipt.employer.name}${receipt.employer.document ? ` · ${receipt.employer.document}` : ''}`} extra={receipt.employer.address} />
      <View style={styles.line}>
        <Text style={styles.label}>Código de conferência</Text>
        <Text style={styles.code} selectable>
          {receipt.code}
        </Text>
      </View>
    </View>
  );
}

function Line({ label, value, extra }: { label: string; value: string; extra?: string | null }) {
  return (
    <View style={styles.line}>
      <Text style={styles.label}>{label}</Text>
      <Text style={styles.value}>{value}</Text>
      {extra ? <Text style={styles.extra}>{extra}</Text> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  card: {
    backgroundColor: colors.surface,
    borderRadius: 20,
    borderWidth: 1.5,
    borderColor: colors.gold,
    paddingHorizontal: 18,
    paddingTop: space[4],
    paddingBottom: space[2],
    shadowColor: colors.sidebar,
    shadowOpacity: 0.08,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: 8 },
    elevation: 2,
  },
  head: { flexDirection: 'row', alignItems: 'flex-end', gap: space[3], paddingBottom: 10 },
  time: { fontFamily: fonts.bold, fontSize: 44, lineHeight: 48, letterSpacing: -1, color: colors.brandStrong, fontVariant: ['tabular-nums'] },
  date: { fontFamily: fonts.semibold, fontSize: 14, color: colors.text },
  nsr: { fontFamily: fonts.regular, fontSize: 12.5, color: colors.muted },
  pin: { width: 34, height: 34, borderRadius: 10, backgroundColor: colors.accentSoft, alignItems: 'center', justifyContent: 'center', alignSelf: 'center' },
  line: { paddingVertical: 9, borderTopWidth: 1, borderStyle: 'dashed', borderTopColor: colors.border, gap: 2 },
  label: { fontFamily: fonts.semibold, fontSize: 11, letterSpacing: 0.6, textTransform: 'uppercase', color: colors.faint },
  value: { fontFamily: fonts.medium, fontSize: 14.5, color: colors.text },
  extra: { fontFamily: fonts.regular, fontSize: 12.5, color: colors.muted },
  code: {
    marginTop: 4,
    backgroundColor: colors.canvas,
    borderRadius: 10,
    paddingVertical: 9,
    paddingHorizontal: 12,
    textAlign: 'center',
    fontFamily: Platform.select({ ios: 'Menlo', android: 'monospace', default: 'monospace' }),
    fontSize: 16,
    letterSpacing: 2,
    color: colors.text,
  },
});

