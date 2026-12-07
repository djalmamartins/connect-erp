import { StyleSheet, Switch, Text, View } from 'react-native';
import { useAuth } from '../../src/auth/AuthContext';
import { ocrAvailable } from '../../src/lib/ocr';
import { useWork } from '../../src/lib/WorkContext';
import { colors, fonts, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Body, Button, Card, Screen } from '../../src/ui/kit';

export default function Conta() {
  const { me, logout, biometric, setBiometric } = useAuth();
  const { queue } = useWork();

  async function toggleBiometric(on: boolean) {
    const ok = await setBiometric(on);
    if (ok) dialog.toast(on ? `O app vai pedir ${biometric.label} ao abrir` : `${biometric.label} desligado`);
  }

  return (
    <Screen title="Conta" tab>
      <Card>
        <Text style={styles.name}>{me?.name ?? ''}</Text>
        <Body muted>{me?.email ?? ''}</Body>
        <View style={{ marginTop: space[2] }}>
          <Body muted>
            {me?.role?.name ?? 'Equipe'}
            {me?.can_record_meters === false ? ' · só consulta as leituras' : ''}
          </Body>
        </View>
      </Card>
      {biometric.available ? (
        <Card>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: space[3] }}>
            <View style={{ flex: 1 }}>
              <Text style={styles.title}>Abrir com {biometric.label}</Text>
              <Body muted style={styles.note}>
                Você continua conectado neste celular. O app pede {biometric.label} ao abrir e ao voltar depois de 5 minutos fora, sem digitar a senha.
              </Body>
            </View>
            <Switch value={biometric.enabled} onValueChange={(on) => void toggleBiometric(on)} trackColor={{ true: colors.brand, false: colors.border }} accessibilityLabel={`Abrir com ${biometric.label}`} />
          </View>
        </Card>
      ) : null}
      <Card>
        <Text style={styles.title}>Leitura dos números na foto</Text>
        <Body muted style={styles.note}>
          {ocrAvailable()
            ? 'Ligada: o celular lê os números do relógio na foto, sem mandar a imagem para fora. Confira sempre antes de confirmar.'
            : 'Indisponível nesta versão do app (no Expo Go não existe). Digite o número que aparece no relógio.'}
        </Body>
      </Card>
      <Button
        title="Sair deste aparelho"
        variant="danger"
        onPress={async () => {
          const waiting = queue.items.length;
          if (
            await dialog.confirm({
              title: 'Sair do Leituras?',
              message: waiting > 0 ? `${waiting} leitura(s) ainda não foram enviadas e serão apagadas deste celular.` : 'As leituras já estão no ERP.',
              confirm: 'Sair',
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
  title: { fontFamily: fonts.semibold, fontSize: 16, color: colors.text, marginBottom: space[1] },
  note: { fontSize: 13, lineHeight: 19 },
});
