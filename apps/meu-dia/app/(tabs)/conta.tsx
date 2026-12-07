import Ionicons from '@expo/vector-icons/Ionicons';
import { useEffect, useState, type ComponentProps, type ReactNode } from 'react';
import { Pressable, ScrollView, StyleSheet, Switch, Text, View } from 'react-native';
import type { Person } from '../../src/api/team';
import { useAuth } from '../../src/auth/AuthContext';
import { usePerson } from '../../src/auth/PersonContext';
import { storage } from '../../src/auth/storage';
import { MORNING_HOUR, REMINDER_MINUTES } from '../../src/lib/day';
import { clearReminders } from '../../src/lib/notify';
import { colors, fonts, radius, space } from '../../src/theme';
import { APP_VERSION } from '../../src/config';
import { openSacApp } from '../../src/lib/sac';
import { dialog } from '../../src/ui/Dialog';
import { Body, Card, CardTitle, Screen } from '../../src/ui/kit';
import { PersonAvatar } from '../../src/ui/PersonAvatar';
import { useOutbox } from '../../src/lib/OutboxContext';

/**
 * Conta: quem está conectado, de quem é o dia mostrado (equipe), lembretes, Face ID / digital e sair.
 * Desenho de 07/12 (ADR 0797): cartão azul, equipe em fotos e opções numa lista, igual ao SAC e ao Leituras.
 */
export default function Account() {
  const { me, api, logout, biometric, setBiometric } = useAuth();
  const outbox = useOutbox();

  async function savedAction(id: string, refused: boolean) {
    const i = await dialog.choose({
      title: refused ? 'O ERP não aceitou' : 'Guardado no celular',
      options: [{ label: refused ? 'Tentar de novo' : 'Enviar agora', icon: 'cloud-upload-outline' }, { label: 'Apagar do celular', icon: 'trash-outline', danger: true }],
    });
    if (i === 0) {
      if (refused) outbox.retry(id);
      else void outbox.sendAll();
    }
    if (i === 1 && (await dialog.confirm({ title: 'Apagar do celular?', message: 'Isto ainda não chegou ao ERP. Fotos guardadas também são apagadas.', confirm: 'Apagar' }))) {
      outbox.discard(id);
    }
  }
  const { person, setPerson } = usePerson();
  const [team, setTeam] = useState<Person[]>([]);
  const [reminders, setReminders] = useState(true);

  useEffect(() => {
    void storage.getReminders().then(setReminders);
    if (me?.can_see_team) api.team().then(setTeam, () => setTeam([]));
  }, [api, me?.can_see_team]);

  async function toggleReminders(on: boolean) {
    setReminders(on);
    await storage.setReminders(on);
    if (!on) await clearReminders();
    dialog.toast(on ? 'Lembretes ligados. Abra a aba Hoje para agendar.' : 'Lembretes desligados');
  }

  async function toggleBiometric(on: boolean) {
    const ok = await setBiometric(on);
    if (ok) dialog.toast(on ? `O app vai pedir ${biometric.label} ao abrir` : `${biometric.label} desligado`);
  }

  async function signOut() {
    const saved = outbox.state.items.length;
    const ok = await dialog.confirm({
      title: 'Sair do Meu Dia?',
      message: saved > 0
        ? `${saved} ação(ões) guardada(s) sem internet ainda não chegaram ao ERP e serão apagadas deste celular.`
        : 'Os lembretes deste celular param até você entrar de novo.',
      confirm: 'Sair',
      undo: saved === 0,
      undoText: 'Para voltar, entre de novo.',
    });
    if (ok) await logout();
  }

  const others = team.filter((p) => p.id !== me?.id);
  const people = me ? [{ id: me.id, name: me.name, short: 'Eu', photo: me.photo ?? null }, ...others.map((p) => ({ id: p.id, name: p.name, short: p.name.split(/\s+/)[0] ?? p.name, photo: null }))] : [];
  const selected = person?.id ?? me?.id;

  return (
    <Screen tab title="Conta">
      {/* Cartão azul com foto, papel e e-mail (ADR 0797), no lugar do cartão branco. */}
      <View style={styles.hero}>
        <View style={styles.heroAvatar}>
          <PersonAvatar name={me?.name} photo={me?.photo} size={58} />
        </View>
        <View style={{ flex: 1, minWidth: 0 }}>
          <Text style={styles.heroName} numberOfLines={2}>
            {me?.name ?? '—'}
          </Text>
          <Text style={styles.heroMail} numberOfLines={1}>
            {me?.email}
          </Text>
          {me?.role?.name ? (
            <Text style={styles.heroRole}>
              {me.role.name}
              {me.can_see_team ? ' · vê a equipe' : ''}
            </Text>
          ) : null}
        </View>
      </View>

      {me?.can_see_team && others.length > 0 ? (
        <Card>
          <Text style={styles.sec}>Ver o dia de</Text>
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.people}>
            {people.map((p) => {
              const on = p.id === selected;
              return (
                <Pressable
                  key={p.id}
                  onPress={() => setPerson(p.id === me!.id ? null : others.find((o) => o.id === p.id) ?? null)}
                  accessibilityRole="radio"
                  accessibilityState={{ selected: on }}
                  accessibilityLabel={p.id === me!.id ? 'Meu dia' : `Dia de ${p.name}`}
                  style={styles.person}
                >
                  <View style={[styles.personRing, on && styles.personRingOn]}>
                    <PersonAvatar name={p.name} photo={p.photo} size={44} />
                  </View>
                  <Text style={[styles.personName, on && { color: colors.brand }]} numberOfLines={1}>
                    {p.short}
                  </Text>
                </Pressable>
              );
            })}
          </ScrollView>
          <Body muted style={{ fontSize: 12.5 }}>Hoje e Semana mostram o dia da pessoa escolhida. Os lembretes do celular continuam sendo só os seus.</Body>
        </Card>
      ) : null}

      <View style={styles.list}>
        <Item icon="notifications" title="Lembretes neste celular" sub={`${REMINDER_MINUTES} min antes e resumo às ${MORNING_HOUR}h com as atrasadas`} first>
          <Switch value={reminders} onValueChange={toggleReminders} trackColor={{ true: colors.success, false: colors.border }} accessibilityLabel="Lembretes neste celular" />
        </Item>
        {biometric.available ? (
          <Item icon="scan" title={`Abrir com ${biometric.label}`} sub="Pede ao abrir e ao voltar depois de 5 minutos fora">
            <Switch value={biometric.enabled} onValueChange={toggleBiometric} trackColor={{ true: colors.success, false: colors.border }} accessibilityLabel={`Abrir com ${biometric.label}`} />
          </Item>
        ) : null}
        {me?.can_attend_sac ? (
          <Item icon="chatbubbles" title="Abrir o SAC" sub="Fila de chamados no app do SAC" onPress={() => void openSacApp()}>
            <Ionicons name="open-outline" size={17} color={colors.faint} />
          </Item>
        ) : null}
        <Item icon="information-circle" title="Versão do app">
          <Text style={styles.version}>Meu Dia {APP_VERSION}</Text>
        </Item>
      </View>

      {outbox.state.items.length > 0 ? (
        <Card>
          <CardTitle>Guardado no celular</CardTitle>
          <Body muted>Sem internet, o que você faz fica aqui e vai sozinho quando o sinal voltar. Toque para enviar agora ou apagar.</Body>
          {outbox.state.items.map((item) => (
            <Text key={item.id} onPress={() => void savedAction(item.id, item.error !== null)} accessibilityRole="button" style={{ fontFamily: fonts.medium, fontSize: 14, color: item.error ? colors.danger : colors.text, paddingVertical: space[2] }}>
              {item.error ? `⚠ ${item.label}: ${item.error}` : `⇡ ${item.label}`}
            </Text>
          ))}
        </Card>
      ) : null}

      <Pressable onPress={signOut} style={({ pressed }) => [styles.signOut, pressed && { opacity: 0.7 }]} accessibilityRole="button" accessibilityLabel="Sair deste aparelho">
        <Ionicons name="log-out-outline" size={18} color={colors.danger} />
        <Text style={styles.signOutText}>Sair deste aparelho</Text>
      </Pressable>
    </Screen>
  );
}

/** Linha da lista de opções: ícone em quadrado azul-claro, título, explicação e o controle à direita. */
function Item({ icon, title, sub, children, onPress, first }: { icon: ComponentProps<typeof Ionicons>['name']; title: string; sub?: string; children?: ReactNode; onPress?: () => void; first?: boolean }) {
  const body = (
    <>
      <View style={styles.itemIcon}>
        <Ionicons name={icon} size={17} color={colors.brand} />
      </View>
      <View style={{ flex: 1, minWidth: 0 }}>
        <Text style={styles.itemTitle}>{title}</Text>
        {sub ? <Text style={styles.itemSub}>{sub}</Text> : null}
      </View>
      {children}
    </>
  );
  return onPress ? (
    <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={title} style={({ pressed }) => [styles.item, !first && styles.itemLine, pressed && { opacity: 0.7 }]}>
      {body}
    </Pressable>
  ) : (
    <View style={[styles.item, !first && styles.itemLine]}>{body}</View>
  );
}

const styles = StyleSheet.create({
  hero: { flexDirection: 'row', alignItems: 'center', gap: space[4], backgroundColor: colors.sidebar, borderRadius: 22, padding: 18 },
  heroAvatar: { borderRadius: 32, borderWidth: 2, borderColor: 'rgba(255,255,255,0.55)' },
  heroName: { fontFamily: fonts.bold, fontSize: 19, color: colors.onBrand },
  heroMail: { fontFamily: fonts.regular, fontSize: 12.5, color: colors.sidebarInk, marginTop: 1 },
  heroRole: { alignSelf: 'flex-start', marginTop: 7, fontFamily: fonts.semibold, fontSize: 11.5, color: '#f0dc95', backgroundColor: 'rgba(240,220,149,0.15)', borderRadius: radius.pill, paddingHorizontal: 9, paddingVertical: 3, overflow: 'hidden' },
  sec: { fontFamily: fonts.bold, fontSize: 12, letterSpacing: 0.8, color: colors.muted, textTransform: 'uppercase', marginBottom: space[3] },
  people: { gap: space[4], paddingBottom: space[3] },
  person: { alignItems: 'center', width: 58 },
  personRing: { padding: 3, borderRadius: 28, borderWidth: 2, borderColor: 'transparent' },
  personRingOn: { borderColor: colors.brand },
  personName: { fontFamily: fonts.semibold, fontSize: 12, color: colors.muted, marginTop: 4 },
  list: { backgroundColor: colors.surface, borderRadius: radius.lg, borderWidth: 1, borderColor: colors.border, overflow: 'hidden' },
  item: { flexDirection: 'row', alignItems: 'center', gap: space[3], paddingVertical: 12, paddingHorizontal: 14, minHeight: 60 },
  itemLine: { borderTopWidth: 1, borderTopColor: colors.surfaceMuted },
  itemIcon: { width: 34, height: 34, borderRadius: 10, backgroundColor: colors.brandSoft, alignItems: 'center', justifyContent: 'center' },
  itemTitle: { fontFamily: fonts.semibold, fontSize: 14.5, color: colors.text },
  itemSub: { fontFamily: fonts.regular, fontSize: 12, color: colors.muted },
  version: { fontFamily: fonts.regular, fontSize: 13, color: colors.muted },
  signOut: { height: 48, borderRadius: 14, borderWidth: 1.5, borderColor: '#f1c4c7', flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 7 },
  signOutText: { fontFamily: fonts.semibold, fontSize: 15, color: colors.danger },
});
