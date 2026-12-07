import Ionicons from '@expo/vector-icons/Ionicons';
import { useState, type ComponentProps, type ReactNode } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useAuth } from '../../src/auth/AuthContext';
import { APP_VERSION } from '../../src/config';
import { initials } from '../../src/lib/format';
import { usePunch } from '../../src/lib/PunchContext';
import { colors, fonts, radius, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Button, Screen } from '../../src/ui/kit';

type IconName = ComponentProps<typeof Ionicons>['name'];

/** Conta (ADR 0794): cartão roxo da pessoa, onde vale o ponto com o raio desenhado, este celular e sair. */
export default function Conta() {
  const { me, logout } = useAuth();
  const { queue } = usePunch();
  const [leaving, setLeaving] = useState(false);
  const places = me?.places ?? [];

  async function leave() {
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
      setLeaving(true);
      await logout();
    }
  }

  return (
    <Screen title="Conta" tab>
      <View style={styles.hero}>
        <View style={styles.avatar}>
          <Text style={styles.avatarText}>{initials(me?.worker.name)}</Text>
        </View>
        <View style={{ flex: 1, gap: 2 }}>
          <Text style={styles.name}>{me?.worker.name ?? ''}</Text>
          <Text style={styles.heroSub}>CPF {me?.worker.document_masked ?? ''}</Text>
          {me?.worker.job ? (
            <View style={styles.role}>
              <Text style={styles.roleText}>{me.worker.job}</Text>
            </View>
          ) : null}
        </View>
      </View>

      <Text style={styles.sec}>Onde vale o ponto</Text>
      {places.length === 0 ? (
        <View style={styles.card}>
          <Text style={[styles.rowSub, { padding: space[4] }]}>Nenhum local de trabalho no mapa ainda. Peça ao gestor para marcar o ponto do prédio.</Text>
        </View>
      ) : (
        places.map((p) => (
          <View key={p.key} style={styles.card}>
            <View style={styles.map} accessibilityLabel={`Raio de ${p.radius_m} metros em volta do ${p.name}`}>
              <View style={[styles.road, { top: 34, transform: [{ rotate: '-8deg' }] }]} />
              <View style={[styles.road, { top: 78, transform: [{ rotate: '6deg' }] }]} />
              <View style={[styles.roadV, { left: '30%' }]} />
              <View style={[styles.roadV, { left: '72%', transform: [{ rotate: '10deg' }] }]} />
              <View style={styles.circle} />
              <View style={styles.pin}>
                <Ionicons name="location" size={30} color={colors.brand} />
              </View>
              <View style={styles.radiusTag}>
                <Text style={styles.radiusText}>raio de {p.radius_m} m</Text>
              </View>
            </View>
            <View style={{ padding: 14, gap: 2 }}>
              <Text style={styles.rowTitle}>{p.name}</Text>
              <Text style={styles.rowSub}>O ponto vale a até {p.radius_m} m daqui, com uma folga pela precisão do GPS.</Text>
            </View>
          </View>
        ))
      )}

      <Text style={styles.sec}>Este celular</Text>
      <View style={styles.card}>
        <Item first icon="briefcase-outline" title="Empregador" sub={me?.worker.employer ?? ''} />
        <Item icon="scan-outline" tint={colors.success} bg={colors.successSoft} title="Face ID ou digital a cada batida" sub="Fica no celular. A Connect só recebe a resposta de que é você." />
        <Item icon="shield-checkmark-outline" title="Seus dados" sub="A localização é lida só na hora de bater o ponto. Cada marcação guarda o local, a hora e um código de conferência." />
        <Item icon="information-circle-outline" tint={colors.goldStrong} bg={colors.accentSoft} title="Versão do app" right={<Text style={styles.version}>Ponto {APP_VERSION}</Text>} />
      </View>

      <Button title="Sair e desligar este celular" variant="danger" busy={leaving} onPress={() => void leave()} />
    </Screen>
  );
}

function Item({ icon, title, sub, right, first, tint = colors.brand, bg = colors.brandSoft }: { icon: IconName; title: string; sub?: string; right?: ReactNode; first?: boolean; tint?: string; bg?: string }) {
  return (
    <View style={[styles.item, !first && styles.itemBorder]}>
      <View style={[styles.itemIcon, { backgroundColor: bg }]}>
        <Ionicons name={icon} size={17} color={tint} />
      </View>
      <View style={{ flex: 1, gap: 1 }}>
        <Text style={styles.rowTitle}>{title}</Text>
        {sub ? <Text style={styles.rowSub}>{sub}</Text> : null}
      </View>
      {right}
    </View>
  );
}

const styles = StyleSheet.create({
  hero: { backgroundColor: colors.sidebar, borderRadius: 22, padding: space[4], flexDirection: 'row', alignItems: 'center', gap: 14 },
  avatar: { width: 58, height: 58, borderRadius: 29, backgroundColor: colors.accentSoft, borderWidth: 2.5, borderColor: colors.gold, alignItems: 'center', justifyContent: 'center' },
  avatarText: { fontFamily: fonts.bold, fontSize: 19, color: colors.warning },
  name: { fontFamily: fonts.bold, fontSize: 17.5, color: '#ffffff' },
  heroSub: { fontFamily: fonts.regular, fontSize: 12.5, color: '#c9bde8' },
  role: { alignSelf: 'flex-start', marginTop: 5, backgroundColor: 'rgba(236,210,122,0.16)', borderRadius: radius.pill, paddingHorizontal: 10, paddingVertical: 3 },
  roleText: { fontFamily: fonts.semibold, fontSize: 12, color: colors.gold },
  sec: { fontFamily: fonts.semibold, fontSize: 12, letterSpacing: 0.8, textTransform: 'uppercase', color: colors.faint, marginTop: space[2] },
  card: { backgroundColor: colors.surface, borderRadius: 18, borderWidth: StyleSheet.hairlineWidth, borderColor: colors.border, overflow: 'hidden' },
  map: { height: 112, backgroundColor: '#f4f1f9', overflow: 'hidden', alignItems: 'center', justifyContent: 'center' },
  road: { position: 'absolute', left: -20, right: -20, height: 10, backgroundColor: '#ffffff' },
  roadV: { position: 'absolute', top: -20, bottom: -20, width: 9, backgroundColor: '#ffffff' },
  circle: { position: 'absolute', width: 92, height: 92, borderRadius: 46, backgroundColor: 'rgba(90,58,166,0.12)', borderWidth: 2, borderColor: 'rgba(90,58,166,0.45)' },
  pin: { marginTop: -24 },
  radiusTag: { position: 'absolute', right: 10, bottom: 8, backgroundColor: colors.surface, borderRadius: radius.pill, paddingHorizontal: 9, paddingVertical: 3 },
  radiusText: { fontFamily: fonts.semibold, fontSize: 11.5, color: colors.brand },
  item: { flexDirection: 'row', alignItems: 'center', gap: space[3], paddingHorizontal: 14, paddingVertical: 12 },
  itemBorder: { borderTopWidth: 1, borderTopColor: colors.border },
  itemIcon: { width: 34, height: 34, borderRadius: 10, alignItems: 'center', justifyContent: 'center' },
  rowTitle: { fontFamily: fonts.semibold, fontSize: 14.5, color: colors.text },
  rowSub: { fontFamily: fonts.regular, fontSize: 12, lineHeight: 17, color: colors.muted },
  version: { fontFamily: fonts.regular, fontSize: 13, color: colors.muted },
});
