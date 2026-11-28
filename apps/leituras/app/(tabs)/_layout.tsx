import { Tabs } from 'expo-router/js-tabs';
import { useWork } from '../../src/lib/WorkContext';
import { colors } from '../../src/theme';
import { FloatingTabBar } from '../../src/ui/FloatingTabBar';

export default function TabsLayout() {
  const { queue } = useWork();
  const waiting = queue.items.length;
  return (
    <Tabs tabBar={(props) => <FloatingTabBar {...props} />} screenOptions={{ headerShown: false, sceneStyle: { backgroundColor: colors.canvas } }}>
      <Tabs.Screen name="index" options={{ title: 'Leituras' }} />
      <Tabs.Screen name="predios" options={{ title: 'Prédio' }} />
      <Tabs.Screen name="enviar" options={{ title: 'Enviar', tabBarBadge: waiting > 0 ? waiting : undefined }} />
      <Tabs.Screen name="conta" options={{ title: 'Conta' }} />
    </Tabs>
  );
}
