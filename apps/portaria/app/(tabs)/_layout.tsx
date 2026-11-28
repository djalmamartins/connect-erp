import { Tabs } from 'expo-router/js-tabs';
import { colors } from '../../src/theme';
import { FloatingTabBar } from '../../src/ui/FloatingTabBar';

export default function TabsLayout() {
  return (
    <Tabs tabBar={(props) => <FloatingTabBar {...props} />} screenOptions={{ headerShown: false, sceneStyle: { backgroundColor: colors.canvas } }}>
      <Tabs.Screen name="index" options={{ title: 'Início' }} />
      <Tabs.Screen name="visitas" options={{ title: 'Visitas' }} />
      <Tabs.Screen name="encomendas" options={{ title: 'Encomendas' }} />
      <Tabs.Screen name="turno" options={{ title: 'Turno' }} />
    </Tabs>
  );
}
