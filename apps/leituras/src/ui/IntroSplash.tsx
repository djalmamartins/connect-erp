import { useEffect, useRef } from 'react';
import { AccessibilityInfo, Animated, Easing, Image, StyleSheet, View } from 'react-native';
import { fonts } from '../theme';
import { INTRO } from './introConfig';

/**
 * Abertura padrão dos apps da Connect (ADR 0703). Este arquivo é IGUAL em todos os apps que usam a abertura
 * padrão (SAC, Ponto, Portaria e Leituras; `php tools/apps-abertura.php` confere); o que muda de um app para
 * outro fica em `introConfig.ts` (fundo, marca, símbolo, nome e cores).
 *
 * No fundo do ícone do app com o floral da Connect, a marca da Connect (a mesma da tela nativa) gira e some,
 * o símbolo do app entra com um pulinho e aparece o nome; depois a tela some revelando o app. Dura cerca de
 * 2,5 s; com "Reduzir movimento" ligado no aparelho mostra só o símbolo e esmaece.
 */
export function IntroSplash({ onReady, onDone }: { onReady?: () => void; onDone: () => void }) {
  const out = useRef(new Animated.Value(0)).current;
  const glyph = useRef(new Animated.Value(0)).current;
  const label = useRef(new Animated.Value(0)).current;
  const exit = useRef(new Animated.Value(0)).current;

  useEffect(() => {
    let alive = true;
    AccessibilityInfo.isReduceMotionEnabled()
      .catch(() => false)
      .then((reduce) => {
        if (!alive) return;
        const timing = (value: Animated.Value, duration: number, easing = Easing.out(Easing.cubic)) =>
          Animated.timing(value, { toValue: 1, duration, easing, useNativeDriver: true });
        const sequence = reduce
          ? Animated.sequence([
              Animated.parallel([timing(out, 1), timing(glyph, 1), timing(label, 1)]),
              Animated.delay(600),
              timing(exit, 250),
            ])
          : Animated.sequence([
              Animated.delay(350),
              timing(out, 350, Easing.inOut(Easing.cubic)),
              Animated.spring(glyph, { toValue: 1, friction: 5, tension: 90, useNativeDriver: true }),
              timing(label, 350),
              Animated.delay(500),
              timing(exit, 350, Easing.in(Easing.cubic)),
            ]);
        sequence.start(({ finished }) => {
          if (finished && alive) onDone();
        });
      });
    return () => {
      alive = false;
    };
  }, [exit, glyph, label, onDone, out]);

  const markStyle = {
    opacity: out.interpolate({ inputRange: [0, 1], outputRange: [1, 0] }),
    transform: [
      { rotate: out.interpolate({ inputRange: [0, 1], outputRange: ['0deg', '-90deg'] }) },
      { scale: out.interpolate({ inputRange: [0, 1], outputRange: [1, 0.2] }) },
    ],
  };
  const glyphStyle = {
    opacity: glyph.interpolate({ inputRange: [0, 0.3, 1], outputRange: [0, 1, 1], extrapolate: 'clamp' }),
    transform: [{ scale: glyph }],
  };
  const labelStyle = {
    opacity: label,
    transform: [{ translateY: label.interpolate({ inputRange: [0, 1], outputRange: [8, 0] }) }],
  };
  const overlayStyle = {
    opacity: exit.interpolate({ inputRange: [0, 1], outputRange: [1, 0] }),
    transform: [{ scale: exit.interpolate({ inputRange: [0, 1], outputRange: [1, 1.06] }) }],
  };
  const box = Math.max(INTRO.markSize, INTRO.glyphSize);

  return (
    <Animated.View
      style={[StyleSheet.absoluteFill, styles.overlay, { backgroundColor: INTRO.backgroundColor }, overlayStyle]}
      onLayout={onReady}
      accessible
      accessibilityLabel={INTRO.accessibilityLabel}
      pointerEvents="none"
    >
      <Image source={INTRO.background} style={StyleSheet.absoluteFill} resizeMode="cover" />
      <View style={{ width: box, height: box, alignItems: 'center', justifyContent: 'center' }}>
        <Animated.Image source={INTRO.mark} style={[styles.layer, { width: INTRO.markSize, height: INTRO.markSize }, markStyle]} resizeMode="contain" />
        <Animated.Image source={INTRO.glyph} style={[{ width: INTRO.glyphSize, height: INTRO.glyphSize }, glyphStyle]} resizeMode="contain" />
      </View>
      <Animated.Text style={[styles.label, { marginTop: box / 2 + 6, color: INTRO.labelColor }, INTRO.labelShadow ? styles.shadow : null, labelStyle]} accessible={false}>
        {INTRO.label}
      </Animated.Text>
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  overlay: { alignItems: 'center', justifyContent: 'center', zIndex: 100 },
  layer: { position: 'absolute' },
  label: { position: 'absolute', top: '50%', fontFamily: fonts.bold, fontSize: 20, letterSpacing: 1.5 },
  shadow: { textShadowColor: 'rgba(0,0,0,0.35)', textShadowOffset: { width: 0, height: 1 }, textShadowRadius: 3 },
});
