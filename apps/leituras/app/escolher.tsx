import { router } from 'expo-router';
import { useMemo, useState } from 'react';
import { StyleSheet, Text, TextInput, View } from 'react-native';
import { useWork } from '../src/lib/WorkContext';
import { distanceLabel } from '../src/lib/reading';
import { colors, controlHeight, fonts, radius, space } from '../src/theme';
import { Body, Empty, IconRow, Loading, Screen } from '../src/ui/kit';

/** Lista dos prédios do acesso (os sem relógio no fim), do mais perto para o mais longe, com busca pelo nome ou endereço. */
export default function Escolher() {
  const { buildings, chooseBuilding, building } = useWork();
  const [q, setQ] = useState('');
  const list = useMemo(() => {
    const term = q.trim().toLocaleLowerCase('pt-BR');
    return (buildings ?? []).filter((b) => term === '' || `${b.name} ${b.address}`.toLocaleLowerCase('pt-BR').includes(term));
  }, [buildings, q]);

  return (
    <Screen title="Escolher o prédio" back="close">
      <TextInput
        value={q}
        onChangeText={setQ}
        placeholder="Buscar pelo nome ou endereço"
        placeholderTextColor={colors.faint}
        style={styles.search}
        accessibilityLabel="Buscar prédio"
        autoCorrect={false}
      />
      {buildings === null ? <Loading /> : null}
      {buildings !== null && list.length === 0 ? <Empty text="Nenhum prédio encontrado." /> : null}
      {list.map((b) => {
        const total = Object.values(b.kinds).reduce((s, k) => s + (k?.total ?? 0), 0);
        const done = Object.values(b.kinds).reduce((s, k) => s + (k?.done ?? 0), 0);
        return (
          <IconRow
            key={b.id}
            icon={b.here ? 'location' : 'business'}
            title={b.name}
            subtitle={[distanceLabel(b.distance_m), b.address, total > 0 ? `${done} de ${total} lidos` : 'sem relógio cadastrado'].filter(Boolean).join(' · ')}
            right={building?.id === b.id ? <Text style={styles.current}>Atual</Text> : undefined}
            onPress={() => {
              chooseBuilding(b.id);
              router.back();
            }}
          />
        );
      })}
      <View style={{ height: space[4] }} />
      <Body muted style={styles.note}>Prédio sem localização aparece no fim da lista. Ao chegar nele, use “Estou aqui” no Início para o app achar sozinho da próxima vez.</Body>
    </Screen>
  );
}

const styles = StyleSheet.create({
  search: {
    height: controlHeight,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surface,
    paddingHorizontal: space[3],
    fontFamily: fonts.regular,
    fontSize: 16,
    color: colors.text,
  },
  current: { fontFamily: fonts.semibold, fontSize: 13, color: colors.brand },
  note: { fontSize: 13, lineHeight: 19 },
});
