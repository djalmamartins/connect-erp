import { StyleSheet, Text, View } from 'react-native';
import type { Receipt } from '../api/ponto';
import { dmy, hm, meters } from '../lib/clock';
import { colors, fonts, radius, space } from '../theme';

/** Comprovante da marcação: empregador, local, pessoa, data e hora, NSR e o código de conferência (Portaria 671). */
export function ReceiptCard({ receipt }: { receipt: Receipt }) {
  const method = receipt.method === 'qr' ? 'QR code da portaria' : receipt.method === 'adjustment' ? 'Ajuste aprovado' : 'Localização (GPS)';
  return (
    <View style={styles.card}>
      <Text style={styles.time}>{hm(receipt.punched_at)}</Text>
      <Text style={styles.date}>{dmy(receipt.punched_at)}</Text>
      <View style={styles.rows}>
        <Line label="Local" value={receipt.place ?? '—'} />
        <Line label="Conferido por" value={`${method}${receipt.distance_m != null ? ` · ${meters(receipt.distance_m)}` : ''}${receipt.offline ? ' · sem internet' : ''}`} />
        <Line label="Pessoa" value={`${receipt.worker.name} · CPF ${receipt.worker.document_masked}`} />
        <Line label="Empregador" value={`${receipt.employer.name}${receipt.employer.document ? ` · ${receipt.employer.document}` : ''}`} />
        {receipt.employer.address ? <Line label="Endereço" value={receipt.employer.address} /> : null}
        <Line label="NSR" value={String(receipt.nsr)} />
        <Line label="Código" value={receipt.code} mono />
      </View>
    </View>
  );
}

function Line({ label, value, mono }: { label: string; value: string; mono?: boolean }) {
  return (
    <View style={styles.line}>
      <Text style={styles.label}>{label}</Text>
      <Text style={[styles.value, mono && { fontVariant: ['tabular-nums'], letterSpacing: 1 }]}>{value}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  card: { backgroundColor: colors.surface, borderRadius: radius.lg, padding: space[5], borderWidth: 2, borderColor: colors.accentLine, gap: space[1] },
  time: { fontFamily: fonts.bold, fontSize: 44, color: colors.brandStrong, textAlign: 'center' },
  date: { fontFamily: fonts.medium, fontSize: 15, color: colors.muted, textAlign: 'center', marginBottom: space[3] },
  rows: { gap: space[2] },
  line: { gap: 2, paddingTop: space[2], borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.border },
  label: { fontFamily: fonts.semibold, fontSize: 11, letterSpacing: 0.5, textTransform: 'uppercase', color: colors.faint },
  value: { fontFamily: fonts.medium, fontSize: 15, color: colors.text },
});
