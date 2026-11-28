import { StyleSheet, Text, View } from 'react-native';
import { useAuth } from '../../src/auth/AuthContext';
import { usePunch } from '../../src/lib/PunchContext';
import { colors, fonts, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Body, Button, Card, CardTitle, Screen } from '../../src/ui/kit';

export default function Conta() {
  const { me, logout } = useAuth();
  const { queue } = usePunch();
  return (
    <Screen title="Conta" tab>
      <Card>
        <Text style={styles.name}>{me?.worker.name ?? ''}</Text>
        <Body muted>
          {me?.worker.job ?? ''} · CPF {me?.worker.document_masked ?? ''}
        </Body>
        <View style={{ marginTop: space[2] }}>
          <Body muted>Empregador: {me?.worker.employer ?? ''}</Body>
        </View>
      </Card>
      <Card>
        <CardTitle>Onde vale o ponto</CardTitle>
        {(me?.places ?? []).length === 0 ? (
          <Body muted>Nenhum local de trabalho no mapa ainda. Peça ao gestor.</Body>
        ) : (
          me?.places.map((p) => (
            <Body key={p.key} muted>
              {p.name} · raio de {p.radius_m} m
            </Body>
          ))
        )}
      </Card>
      <Card>
        <CardTitle>Seus dados</CardTitle>
        <Body muted style={styles.note}>
          A localização é lida só na hora de bater o ponto. O Face ID e a digital ficam no celular: o app só recebe a resposta de que é você. Cada marcação guarda o local, a hora e um código de conferência.
        </Body>
      </Card>
      <Button
        title="Sair e desligar este celular"
        variant="danger"
        onPress={async () => {
          const waiting = queue.items.length;
          if (
            await dialog.confirm({
              title: 'Desligar este celular do ponto?',
              message:
                (waiting > 0 ? `${waiting} marcação(ões) feitas sem internet ainda não chegaram e serão apagadas. ` : '') +
                'Para voltar a bater ponto, peça um código novo ao gestor.',
              confirm: 'Sair e desligar',
              undo: false,
            })
          ) {
            await logout();
          }
        }}
      />
    </Screen>
  );
}

const styles = StyleSheet.create({
  name: { fontFamily: fonts.bold, fontSize: 20, color: colors.text },
  note: { fontSize: 13, lineHeight: 19 },
});
