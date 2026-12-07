import { StyleSheet, Text, View } from 'react-native';
import { useAuth } from '../../src/auth/AuthContext';
import { apiBaseUrl } from '../../src/config';
import { meuDiaWebUrl, openMeuDia } from '../../src/lib/apps';
import { colors, fonts, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Body, Button, Card, IconRow, Screen } from '../../src/ui/kit';
import { PersonAvatar } from '../../src/ui/PersonAvatar';
import { useOutbox } from '../../src/lib/OutboxContext';

export default function Perfil() {
  const { me, logout } = useAuth();
  const outbox = useOutbox();
  return (
    <Screen title="Perfil" tab>
      <Card>
        <View style={styles.head}>
          <PersonAvatar name={me?.name} photo={me?.photo} size={56} />
          <View style={{ flex: 1 }}>
            <Text style={styles.name}>{me?.name ?? ''}</Text>
            <Body muted>{me?.email ?? ''}</Body>
          </View>
        </View>
        <View style={{ marginTop: space[2] }}>
          <Body muted>{me?.role?.name ?? 'Equipe'}{me?.can_attend_sac ? ' · atende chamados' : ' · só acompanha chamados'}</Body>
        </View>
      </Card>
      <IconRow icon="calendar" tint={colors.accent} bg={colors.accentSoft} title="Abrir o Meu Dia" subtitle="Agenda do dia, visitas e tarefas" onPress={() => void openMeuDia(meuDiaWebUrl(apiBaseUrl()))} />
      <Body muted style={styles.note}>
        Avisos no celular: chamado novo, resposta de quem pediu e chamado passado para você. Para desligar, use os ajustes de notificação do celular.
      </Body>
      <Button
        title="Sair deste aparelho"
        variant="danger"
        onPress={async () => {
          const waiting = outbox.state.items.length;
          const message = waiting > 0
            ? `${waiting} envio(s) guardado(s) sem internet ainda não chegaram ao ERP e serão apagados deste celular.`
            : 'Este celular deixa de receber os avisos dos chamados.';
          if (await dialog.confirm({ title: 'Sair do SAC?', message, confirm: 'Sair' })) {
            await logout();
          }
        }}
      />
    </Screen>
  );
}

const styles = StyleSheet.create({
  head: { flexDirection: 'row', alignItems: 'center', gap: space[3] },
  name: { fontFamily: fonts.bold, fontSize: 20, color: colors.text },
  note: { fontSize: 13, lineHeight: 19 },
});
