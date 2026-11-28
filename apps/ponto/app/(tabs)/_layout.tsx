import { Tabs } from 'expo-router/js-tabs';
import { usePunch } from '../../src/lib/PunchContext';
import { colors } from '../../src/theme';
import { FloatingTabBar } from '../../src/ui/FloatingTabBar';

export default function TabsLayout() {
  const { queue } = usePunch();
  const waiting = queue.items.length;
  return (
    <Tabs tabBar={(props) => <FloatingTabBar {...props} />} screenOptions={{ headerShown: false, sceneStyle: { backgroundColor: colors.canvas } }}>
      <Tabs.Screen name="index" options={{ title: 'Ponto', tabBarBadge: waiting > 0 ? waiting : undefined }} />
      <Tabs.Screen name="mes" options={{ title: 'Mês' }} />
      <Tabs.Screen name="comprovantes" options={{ title: 'Comprovantes' }} />
      <Tabs.Screen name="conta" options={{ title: 'Conta' }} />
    </Tabs>
  );
}
