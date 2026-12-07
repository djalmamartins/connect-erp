import Ionicons from '@expo/vector-icons/Ionicons';
import { router } from 'expo-router';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import type { Ticket } from '../api/sac';
import { ago, CHANNEL_LABELS, channelOf, dueBadge, highlightParts, PRIORITY_COLORS, PRIORITY_LABELS, ticketKind, type Channel } from '../lib/tickets';
import { PersonAvatar } from './PersonAvatar';
import { colors, fonts, space } from '../theme';

/** Cor e ícone do selo de cada canal: verde só no WhatsApp, dourado no app, cinza nos outros (prévia aprovada em 27/11). */
const CHANNEL_TONE: Record<Channel, { bg: string; fg: string; icon: React.ComponentProps<typeof Ionicons>['name'] }> = {
  whatsapp: { bg: colors.successSoft, fg: colors.success, icon: 'logo-whatsapp' },
  app: { bg: colors.accentSoft, fg: colors.warning, icon: 'phone-portrait' },
  telefone: { bg: colors.surfaceMuted, fg: colors.info, icon: 'call-outline' },
  presencial: { bg: colors.surfaceMuted, fg: colors.info, icon: 'walk-outline' },
  site: { bg: colors.surfaceMuted, fg: colors.info, icon: 'globe-outline' },
  email: { bg: colors.surfaceMuted, fg: colors.info, icon: 'mail-outline' },
  equipe: { bg: colors.surfaceMuted, fg: colors.info, icon: 'people-outline' },
};

/**
 * Linha da fila do SAC (ADR 0792): faixa da cor da prioridade à esquerda; assunto primeiro; condomínio e unidade;
 * canal, quem pediu e o prazo num selo (vermelho quando atrasado); protocolo e há quanto tempo, pequenos, embaixo.
 * À direita, a foto ou as iniciais de quem atende (avatar único, ADR 0699). Na busca, a palavra buscada fica marcada.
 */
export function TicketRow({ ticket: t, highlight = '' }: { ticket: Ticket; highlight?: string }) {
  const channel = channelOf(t);
  const tone = CHANNEL_TONE[channel];
  const oc = ticketKind(t) === 'ocorrencia';
  const due = dueBadge(t);
  const subject = `${oc ? 'Ocorrência: ' : ''}${t.subject}`;
  const place = [t.condominium?.name, t.unit?.label].filter((v): v is string => !!v && v.trim() !== '');
  return (
    <Pressable
      onPress={() => router.push(`/chamados/${t.id}`)}
      accessibilityRole="button"
      accessibilityLabel={`${subject}, ${place.join(', ')}, ${CHANNEL_LABELS[channel]}, prioridade ${PRIORITY_LABELS[t.priority]}, ${due.text}${t.assigned_to ? `, com ${t.assigned_to.name}` : ', sem responsável'}, protocolo ${t.protocol}`}
      style={({ pressed }) => [styles.row, due.late && styles.late, pressed && { opacity: 0.75 }]}
    >
      <View style={[styles.stripe, { backgroundColor: PRIORITY_COLORS[t.priority] }]} />
      <View style={styles.body}>
        <View style={styles.top}>
          <View style={{ flex: 1 }}>
            <Text style={styles.subject} numberOfLines={2}>
              {highlightParts(subject, highlight).map((part, i) => (
                <Text key={i} style={part.hit ? styles.hit : undefined}>
                  {part.text}
                </Text>
              ))}
            </Text>
            {place.length > 0 ? (
              <Text style={styles.place} numberOfLines={1}>
                {place[0]}
                {place[1] ? <Text style={styles.unit}> · {place[1]}</Text> : null}
              </Text>
            ) : null}
          </View>
          {t.assigned_to ? (
            <PersonAvatar name={t.assigned_to.name} photo={t.assigned_to.photo} size={28} />
          ) : (
            <View style={styles.nobody}>
              <Ionicons name="person-outline" size={13} color={colors.faint} />
            </View>
          )}
        </View>
        <View style={styles.meta}>
          <View style={[styles.chip, { backgroundColor: tone.bg }]}>
            <Ionicons name={tone.icon} size={11} color={tone.fg} />
            <Text style={[styles.chipText, { color: tone.fg }]}>{CHANNEL_LABELS[channel]}</Text>
          </View>
          <Text style={styles.who} numberOfLines={1}>
            {t.requester.name ?? ''}
          </Text>
          <View style={[styles.due, due.late && styles.dueLate]}>
            <Text style={[styles.dueText, due.late && styles.dueTextLate]}>{due.text}</Text>
          </View>
        </View>
        <Text style={styles.protocol}>
          {t.protocol} · {ago(t.created_at)}
        </Text>
      </View>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', backgroundColor: colors.surface, borderRadius: 15, borderWidth: 1, borderColor: colors.border, overflow: 'hidden' },
  late: { borderColor: '#f3c3c7' },
  stripe: { width: 5 },
  body: { flex: 1, paddingVertical: space[3], paddingHorizontal: space[3], gap: 2 },
  top: { flexDirection: 'row', alignItems: 'flex-start', gap: space[3] },
  subject: { fontFamily: fonts.bold, fontSize: 15.5, lineHeight: 20, color: colors.text },
  hit: { backgroundColor: '#f3e3a8' },
  place: { fontFamily: fonts.regular, fontSize: 13, color: colors.muted, marginTop: 2 },
  unit: { fontFamily: fonts.semibold, color: colors.text },
  nobody: { width: 28, height: 28, borderRadius: 14, borderWidth: 1.5, borderStyle: 'dashed', borderColor: colors.faint, alignItems: 'center', justifyContent: 'center' },
  meta: { flexDirection: 'row', alignItems: 'center', gap: 6, marginTop: space[2] },
  chip: { flexDirection: 'row', alignItems: 'center', gap: 4, borderRadius: 8, paddingHorizontal: 7, paddingVertical: 2 },
  chipText: { fontFamily: fonts.bold, fontSize: 11 },
  who: { flex: 1, fontFamily: fonts.regular, fontSize: 12, color: colors.muted },
  due: { borderRadius: 999, paddingHorizontal: 8, paddingVertical: 3, backgroundColor: colors.surfaceMuted },
  dueLate: { backgroundColor: colors.danger },
  dueText: { fontFamily: fonts.semibold, fontSize: 11.5, color: colors.info },
  dueTextLate: { color: colors.onBrand },
  protocol: { fontFamily: fonts.regular, fontSize: 11, color: colors.faint, marginTop: 6, letterSpacing: 0.2, fontVariant: ['tabular-nums'] },
});
