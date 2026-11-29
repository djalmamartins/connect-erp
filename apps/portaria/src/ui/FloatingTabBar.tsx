import Ionicons from '@expo/vector-icons/Ionicons';
import { BlurView } from 'expo-blur';
import type { BottomTabBarProps } from 'expo-router/js-tabs';
import { useEffect, useRef, useState } from 'react';
import { Animated, Platform, Pressable, StyleSheet, Text, View, type LayoutChangeEvent } from 'react-native';
import { fonts, space } from '../theme';
import { TAB_BAR } from './tabBarConfig';
import { expandTabBar, tabBarProgress } from './tabBarMotion';

/** Altura da barra no tamanho normal; pequena ela fica com COMPACT_SCALE disso. */
export const TAB_BAR_HEIGHT = 66;
const PAD = 5;
const COMPACT_SCALE = 0.8;

/** Marca de aviso: número (até 99+) ou só o ponto vermelho com tabBarBadge: '•'. */
function badgeOf(value: unknown): { kind: 'none' } | { kind: 'dot' } | { kind: 'count'; text: string } {
  if (typeof value === 'number') {
    return value > 0 ? { kind: 'count', text: value > 99 ? '99+' : String(value) } : { kind: 'none' };
  }
  if (typeof value === 'string' && value.trim() !== '') {
    return value === '•' ? { kind: 'dot' } : { kind: 'count', text: value };
  }
  return { kind: 'none' };
}

/**
 * Barra de abas de baixo (ADR 0722): pílula flutuante de vidro, solta das bordas, com borda clara, sombra
 * macia e o fundo arredondado da aba aberta deslizando de uma aba para a outra. Ao rolar o conteúdo para
 * cima ela encolhe e esconde os nomes; ao voltar para cima, chegar ao topo ou tocar num ícone ela volta ao
 * normal. Arquivo igual em todos os apps de celular; o que é de cada app (ícones e cores) fica em
 * tabBarConfig.ts. Fica por cima do conteúdo, então as telas de aba deixam espaço no fim (Screen com `tab`).
 */
export function FloatingTabBar({ state, descriptors, emitter, navigateToTab, insets }: BottomTabBarProps) {
  const [width, setWidth] = useState(0);
  const count = Math.max(state.routes.length, 1);
  const itemWidth = width > 0 ? (width - PAD * 2) / count : 0;
  const slide = useRef(new Animated.Value(state.index)).current;

  useEffect(() => {
    expandTabBar();
    Animated.spring(slide, { toValue: state.index, useNativeDriver: true, damping: 22, stiffness: 260, mass: 0.8 }).start();
  }, [state.index, slide]);

  const scale = tabBarProgress.interpolate({ inputRange: [0, 1], outputRange: [1, COMPACT_SCALE] });
  // Encolhe em direção ao fundo da tela, não ao meio da barra.
  const drop = tabBarProgress.interpolate({ inputRange: [0, 1], outputRange: [0, (TAB_BAR_HEIGHT * (1 - COMPACT_SCALE)) / 2 + 2] });
  const labelOpacity = tabBarProgress.interpolate({ inputRange: [0, 0.45], outputRange: [1, 0], extrapolate: 'clamp' });
  const iconShift = tabBarProgress.interpolate({ inputRange: [0, 1], outputRange: [0, 7] });
  const iconScale = tabBarProgress.interpolate({ inputRange: [0, 1], outputRange: [1, 1.1] });
  const indicatorX = Animated.multiply(slide, itemWidth);

  const onLayout = (e: LayoutChangeEvent) => setWidth(e.nativeEvent.layout.width);

  return (
    <View pointerEvents="box-none" style={[styles.wrap, { paddingBottom: Math.max(insets.bottom, space[3]) }]}>
      <Animated.View style={[styles.shadow, { shadowColor: TAB_BAR.shadowColor, transform: [{ translateY: drop }, { scale }] }]}>
        <View style={styles.bar} onLayout={onLayout} accessibilityRole="tablist">
          <BlurView intensity={80} tint="light" style={StyleSheet.absoluteFill} />
          <View style={[StyleSheet.absoluteFill, { backgroundColor: Platform.OS === 'android' ? TAB_BAR.glassAndroid : TAB_BAR.glass }]} />
          {/* Brilho no alto e sombra leve embaixo: dá o volume do vidro (sem biblioteca de degradê). */}
          <View pointerEvents="none" style={styles.shine} />
          <View pointerEvents="none" style={styles.shineTop} />
          <View pointerEvents="none" style={styles.shade} />
          <View pointerEvents="none" style={styles.innerRim} />
          {itemWidth > 0 ? (
            <Animated.View
              pointerEvents="none"
              style={[styles.indicator, { width: itemWidth, backgroundColor: TAB_BAR.activeBg, transform: [{ translateX: indicatorX }] }]}
            />
          ) : null}
          {state.routes.map((route, index) => {
            const focused = state.index === index;
            const options = descriptors[route.key]?.options ?? {};
            const label = typeof options.title === 'string' ? options.title : route.name;
            const [outline, filled] = TAB_BAR.icons[route.name] ?? ['ellipse-outline', 'ellipse'];
            const badge = badgeOf(options.tabBarBadge);
            const color = focused ? TAB_BAR.activeColor : TAB_BAR.inactiveColor;
            const onPress = () => {
              expandTabBar();
              const event = emitter.emit({ type: 'tabPress', target: route.key, canPreventDefault: true });
              if (!focused && !event.defaultPrevented) {
                navigateToTab(route.key);
              }
            };
            return (
              <Pressable
                key={route.key}
                onPress={onPress}
                onLongPress={() => emitter.emit({ type: 'tabLongPress', target: route.key })}
                accessibilityRole="tab"
                accessibilityLabel={badge.kind === 'count' ? `${label}, ${badge.text} pendente` : badge.kind === 'dot' ? `${label}, novidade` : label}
                accessibilityState={{ selected: focused }}
                style={({ pressed }) => [styles.item, pressed && { opacity: 0.6 }]}
              >
                <Animated.View style={{ transform: [{ translateY: iconShift }, { scale: iconScale }] }}>
                  <Ionicons name={focused ? filled : outline} size={23} color={color} />
                  {badge.kind === 'dot' ? <View style={styles.dot} /> : null}
                  {badge.kind === 'count' ? (
                    <View style={styles.count}>
                      <Text style={styles.countText}>{badge.text}</Text>
                    </View>
                  ) : null}
                </Animated.View>
                <Animated.Text
                  style={[styles.label, { color, opacity: labelOpacity }, focused && styles.labelActive]}
                  numberOfLines={1}
                >
                  {label}
                </Animated.Text>
              </Pressable>
            );
          })}
        </View>
      </Animated.View>
    </View>
  );
}

const RED = '#e5383b';

const styles = StyleSheet.create({
  wrap: { position: 'absolute', left: 0, right: 0, bottom: 0, paddingHorizontal: space[3] },
  // A sombra fica fora da parte que corta (overflow), senão o iPhone some com ela.
  shadow: {
    borderRadius: TAB_BAR_HEIGHT / 2,
    ...Platform.select({
      ios: { shadowOpacity: 0.18, shadowRadius: 24, shadowOffset: { width: 0, height: 12 } },
      android: { elevation: 12, backgroundColor: 'transparent' },
      default: { boxShadow: '0 12px 30px rgba(0,0,0,0.16), 0 2px 6px rgba(0,0,0,0.06)' },
    }),
  },
  bar: {
    flexDirection: 'row',
    height: TAB_BAR_HEIGHT,
    borderRadius: TAB_BAR_HEIGHT / 2,
    padding: PAD,
    overflow: 'hidden',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.95)',
  },
  shine: { position: 'absolute', top: 0, left: 0, right: 0, height: '55%', backgroundColor: 'rgba(255,255,255,0.16)' },
  shineTop: { position: 'absolute', top: 0, left: 0, right: 0, height: '28%', backgroundColor: 'rgba(255,255,255,0.2)' },
  shade: { position: 'absolute', bottom: 0, left: 0, right: 0, height: '30%', backgroundColor: 'rgba(0,0,0,0.025)' },
  // Segunda borda por dentro, mais fraca: o acabamento arredondado da pílula.
  innerRim: {
    position: 'absolute',
    top: 1.5,
    left: 1.5,
    right: 1.5,
    bottom: 1.5,
    borderRadius: TAB_BAR_HEIGHT / 2 - 2,
    borderWidth: 1,
    borderColor: 'rgba(0,0,0,0.04)',
  },
  indicator: {
    position: 'absolute',
    top: PAD,
    bottom: PAD,
    left: PAD,
    borderRadius: (TAB_BAR_HEIGHT - PAD * 2) / 2,
    borderWidth: StyleSheet.hairlineWidth,
    borderColor: 'rgba(255,255,255,0.7)',
  },
  item: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: 2 },
  label: { fontFamily: fonts.medium, fontSize: 10.5 },
  labelActive: { fontFamily: fonts.semibold },
  dot: {
    position: 'absolute',
    right: -3,
    bottom: -1,
    width: 10,
    height: 10,
    borderRadius: 5,
    backgroundColor: RED,
    borderWidth: 1.5,
    borderColor: '#fff',
  },
  count: {
    position: 'absolute',
    top: -5,
    left: 14,
    minWidth: 18,
    height: 18,
    borderRadius: 9,
    paddingHorizontal: 5,
    backgroundColor: RED,
    borderWidth: 1.5,
    borderColor: '#fff',
    alignItems: 'center',
    justifyContent: 'center',
  },
  countText: { fontFamily: fonts.bold, fontSize: 10, color: '#fff' },
});
