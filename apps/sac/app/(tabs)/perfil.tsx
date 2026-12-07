import Ionicons from '@expo/vector-icons/Ionicons';
import { useState, type ComponentProps, type ReactNode } from 'react';
import { Linking, Pressable, StyleSheet, Switch, Text, View } from 'react-native';
import { ApiError } from '../../src/api/client';
import { useAuth } from '../../src/auth/AuthContext';
import { apiBaseUrl, APP_VERSION } from '../../src/config';
import { meuDiaWebUrl, openMeuDia } from '../../src/lib/apps';
import { useOutbox } from '../../src/lib/OutboxContext';
import { presenceText } from '../../src/lib/tickets';
import { useResource } from '../../src/lib/useResource';
import { colors, fonts, radius, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Button, Screen } from '../../src/ui/kit';
import { PersonAvatar } from '../../src/ui/PersonAvatar';

/**
 * Perfil (ADR 0792): cartão escuro com foto, nome, e-mail e papel; opções em lista (balão do site, Face ID,
 * avisos, Meu Dia e versão) e Sair com contorno vermelho, como a Conta do Leituras.
 * A chave do balão do site saiu da Fila e veio para cá; na Fila fica só o selo "Online no site".
 */
export default function Perfil() {
  const { api, me, logout, biometric, setBiometric } = useAuth();
  const outbox = useOutbox();
  const presence = useResource(() => (me?.can_attend_sac ? api.presence() : Promise.resolve(null)), [me?.can_attend_sac]);
  const [saving, setSaving] = useState(false);

  async function togglePresence(value: boolean) {
    setSaving(true);
    try {
      await api.setPresence(value);
      await presence.reload();
    } catch (e) {
      await dialog.notice({ title: 'Não deu certo', message: e instanceof ApiError ? e.message : 'Tente de novo em instantes.', tone: 'error' });
    } finally {
      setSaving(false);
    }
  }

  async function toggleBiometric(on: boolean) {
    const ok = await setBiometric(on);
    if (ok) dialog.toast(on ? `O SAC vai pedir ${biometric.label} ao abrir` : `${biometric.label} desligado`);
  }

  async function signOut() {
    const waiting = outbox.state.items.length;
    const message = waiting > 0
      ? `${waiting} envio(s) guardado(s) sem internet ainda não chegaram ao ERP e serão apagados deste celular.`
      : 'Este celular deixa de receber os avisos dos chamados.';
    if (await dialog.confirm({ title: 'Sair do SAC?', message, confirm: 'Sair' })) {
      await logout();
    }
  }

  const p = presence.data;
  return (
    <Screen title="Perfil" tab>
      <View style={styles.hero}>
        <PersonAvatar name={me?.name} photo={me?.photo} size={60} light />
        <View style={{ flex: 1, gap: 2 }}>
          <Text style={styles.name} numberOfLines={2}>{me?.name ?? ''}</Text>
          <Text style={styles.email} numberOfLines={1}>{me?.email ?? ''}</Text>
          <View style={styles.role}>
            <Text style={styles.roleText}>{me?.role?.name ?? 'Equipe'}{me?.can_attend_sac ? ' · atende chamados' : ' · só acompanha'}</Text>
          </View>
        </View>
      </View>

      <View style={styles.list}>
        {p ? (
          <Item icon="chatbubbles" title="Aparecer no balão do site" subtitle={p.public ? presenceText(p).title : `O balão mostra a equipe ${p.hours}`} first>
            <Switch value={p.public} onValueChange={(v) => void togglePresence(v)} disabled={saving} trackColor={{ true: colors.success, false: colors.border }} thumbColor={colors.surface} accessibilityLabel="Aparecer no balão do site" />
          </Item>
        ) : null}
        {biometric.available ? (
          <Item icon={biometric.label === 'Face ID' ? 'scan' : 'finger-print'} title={`Abrir com ${biometric.label}`} subtitle="Pede ao abrir e ao voltar depois de 5 minutos fora" first={!p}>
            <Switch value={biometric.enabled} onValueChange={(on) => void toggleBiometric(on)} trackColor={{ true: colors.success, false: colors.border }} thumbColor={colors.surface} accessibilityLabel={`Abrir com ${biometric.label}`} />
          </Item>
        ) : null}
        <Item icon="notifications" title="Avisos no celular" subtitle="Chamado novo, resposta e chamado passado para você" onPress={() => void Linking.openSettings()} first={!p && !biometric.available}>
          <Ionicons name="chevron-forward" size={17} color={colors.faint} />
        </Item>
        <Item icon="calendar" title="Abrir o Meu Dia" subtitle="Agenda do dia, visitas e tarefas" onPress={() => void openMeuDia(meuDiaWebUrl(apiBaseUrl()))}>
          <Ionicons name="open-outline" size={16} color={colors.faint} />
        </Item>
        <Item icon="information-circle" title="Versão do app">
          <Text style={styles.version}>SAC {APP_VERSION}</Text>
        </Item>
      </View>

      <Button title="Sair deste aparelho" icon="log-out-outline" variant="outline-danger" onPress={() => void signOut()} />
    </Screen>
  );
}

function Item({ icon, title, subtitle, onPress, first, children }: { icon: ComponentProps<typeof Ionicons>['name']; title: string; subtitle?: string; onPress?: () => void; first?: boolean; children?: ReactNode }) {
  const body = (
    <>
      <View style={styles.itemIcon}>
        <Ionicons name={icon} size={17} color={colors.accent} />
      </View>
      <View style={{ flex: 1 }}>
        <Text style={styles.itemTitle}>{title}</Text>
        {subtitle ? <Text style={styles.itemSub}>{subtitle}</Text> : null}
      </View>
      {children}
    </>
  );
  const style = [styles.item, !first && styles.itemLine];
  return onPress ? (
    <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={title} style={({ pressed }) => [...style, pressed && { opacity: 0.7 }]}>
      {body}
    </Pressable>
  ) : (
    <View style={style}>{body}</View>
  );
}

const styles = StyleSheet.create({
  hero: { flexDirection: 'row', alignItems: 'center', gap: space[4], backgroundColor: colors.sidebar, borderRadius: radius.xl + 2, padding: space[5] },
  name: { fontFamily: fonts.bold, fontSize: 19, color: colors.surface },
  email: { fontFamily: fonts.regular, fontSize: 13, color: '#d8cfae' },
  role: { alignSelf: 'flex-start', marginTop: 6, backgroundColor: 'rgba(233,212,138,0.14)', borderRadius: radius.pill, paddingHorizontal: 9, paddingVertical: 3 },
  roleText: { fontFamily: fonts.semibold, fontSize: 12, color: colors.onDark },
  list: { backgroundColor: colors.surface, borderRadius: radius.lg, borderWidth: 1, borderColor: colors.border, overflow: 'hidden' },
  item: { flexDirection: 'row', alignItems: 'center', gap: space[3], paddingVertical: space[3], paddingHorizontal: space[4] },
  itemLine: { borderTopWidth: 1, borderTopColor: '#eef0ee' },
  itemIcon: { width: 34, height: 34, borderRadius: 10, backgroundColor: colors.accentSoft, alignItems: 'center', justifyContent: 'center' },
  itemTitle: { fontFamily: fonts.semibold, fontSize: 15, color: colors.text },
  itemSub: { fontFamily: fonts.regular, fontSize: 12.5, color: colors.muted },
  version: { fontFamily: fonts.medium, fontSize: 13, color: colors.muted },
});
