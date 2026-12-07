import { useEffect, useState } from 'react';
import { Switch, Text, View } from 'react-native';
import type { Person } from '../../src/api/team';
import { useAuth } from '../../src/auth/AuthContext';
import { usePerson } from '../../src/auth/PersonContext';
import { storage } from '../../src/auth/storage';
import { MORNING_HOUR, REMINDER_MINUTES } from '../../src/lib/day';
import { clearReminders } from '../../src/lib/notify';
import { colors, fonts, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Body, Button, Card, CardTitle, Choice, Screen } from '../../src/ui/kit';
import { PersonAvatar } from '../../src/ui/PersonAvatar';
import { useOutbox } from '../../src/lib/OutboxContext';

/** Conta: quem está conectado, de quem é o dia mostrado (equipe), lembretes, Face ID / digital e sair. */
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

  return (
    <Screen tab title="Conta">
      <Card>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: space[3] }}>
          <PersonAvatar name={me?.name} photo={me?.photo} size={56} />
          <View style={{ flex: 1 }}>
            <CardTitle>{me?.name ?? '—'}</CardTitle>
            <Body muted>{me?.email}</Body>
          </View>
        </View>
      </Card>

      {me?.can_see_team && team.length > 0 ? (
        <Card>
          <CardTitle>Ver o dia de</CardTitle>
          <Choice
            label="Pessoa da equipe"
            options={[{ value: me.id, label: 'Eu' }, ...team.filter((p) => p.id !== me.id).map((p) => ({ value: p.id, label: p.name }))]}
            value={person?.id ?? me.id}
            onChange={(id) => setPerson(id === me.id ? null : team.find((p) => p.id === id) ?? null)}
          />
          <Body muted>As abas Hoje e Semana passam a mostrar o dia dessa pessoa. Os lembretes do celular continuam sendo só os seus.</Body>
        </Card>
      ) : null}

      <Card>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: space[3] }}>
          <View style={{ flex: 1 }}>
            <CardTitle>Lembretes neste celular</CardTitle>
            <Text style={{ fontFamily: fonts.regular, fontSize: 13, color: colors.muted }}>
              {REMINDER_MINUTES} minutos antes de cada compromisso e um resumo às {MORNING_HOUR}h com as tarefas atrasadas.
            </Text>
          </View>
          <Switch value={reminders} onValueChange={toggleReminders} trackColor={{ true: colors.brand, false: colors.border }} accessibilityLabel="Lembretes neste celular" />
        </View>
      </Card>

      {biometric.available ? (
        <Card>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: space[3] }}>
            <View style={{ flex: 1 }}>
              <CardTitle>Abrir com {biometric.label}</CardTitle>
              <Text style={{ fontFamily: fonts.regular, fontSize: 13, color: colors.muted }}>
                Pede ao abrir o app e ao voltar depois de 5 minutos fora. A sua agenda fica protegida se alguém pegar o celular.
              </Text>
            </View>
            <Switch value={biometric.enabled} onValueChange={toggleBiometric} trackColor={{ true: colors.brand, false: colors.border }} accessibilityLabel={`Abrir com ${biometric.label}`} />
          </View>
        </Card>
      ) : null}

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
      <Button title="Sair" variant="danger" onPress={signOut} />
      <Body muted style={{ textAlign: 'center', fontSize: 12 }}>
        Meu Dia · Connect Condomínios
      </Body>
    </Screen>
  );
}
