import { useEffect, useRef } from 'react';
import { AccessibilityInfo, Animated, Easing, Image, StyleSheet, View } from 'react-native';
import { colors, fonts } from '../theme';

const BACKGROUND = require('../../assets/intro-background.jpg');
const MARK = require('../../assets/intro-mark.png');
const HEADSET = require('../../assets/intro-headset.png');

export const INTRO_GRAY = '#eceeed';
/** Mesmo tamanho da imagem da tela nativa (imageWidth do app.json), para a troca não pular. */
const MARK_SIZE = 64;
const HEADSET_SIZE = 54;

/**
 * Abertura do SAC: no cinza com o floral branco da Connect, a marca dourada (a mesma da tela
 * nativa) gira e some, o fone entra com um pulinho e aparece "SAC"; depois a tela some revelando
 * o app. Dura cerca de 2,6 s; com "Reduzir movimento" ligado mostra só o fone e esmaece.
 */
export function IntroSplash({ onReady, onDone }: { onReady?: () => void; onDone: () => void }) {
  const out = useRef(new Animated.Value(0)).current;
  const headset = useRef(new Animated.Value(0)).current;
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
              Animated.parallel([timing(out, 1), timing(headset, 1), timing(label, 1)]),
              Animated.delay(600),
              timing(exit, 250),
            ])
          : Animated.sequence([
              Animated.delay(350),
              timing(out, 350, Easing.inOut(Easing.cubic)),
              Animated.spring(headset, { toValue: 1, friction: 5, tension: 90, useNativeDriver: true }),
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
  }, [exit, headset, label, onDone, out]);

  const markStyle = {
    opacity: out.interpolate({ inputRange: [0, 1], outputRange: [1, 0] }),
    transform: [
      { rotate: out.interpolate({ inputRange: [0, 1], outputRange: ['0deg', '-90deg'] }) },
      { scale: out.interpolate({ inputRange: [0, 1], outputRange: [1, 0.2] }) },
    ],
  };
  const headsetStyle = {
    opacity: headset.interpolate({ inputRange: [0, 0.3, 1], outputRange: [0, 1, 1], extrapolate: 'clamp' }),
    transform: [{ scale: headset }],
  };
  const labelStyle = {
    opacity: label,
    transform: [{ translateY: label.interpolate({ inputRange: [0, 1], outputRange: [8, 0] }) }],
  };
  const overlayStyle = {
    opacity: exit.interpolate({ inputRange: [0, 1], outputRange: [1, 0] }),
    transform: [{ scale: exit.interpolate({ inputRange: [0, 1], outputRange: [1, 1.06] }) }],
  };

  return (
    <Animated.View
      style={[StyleSheet.absoluteFill, styles.overlay, overlayStyle]}
      onLayout={onReady}
      accessible
      accessibilityLabel="Connect SAC"
      pointerEvents="none"
    >
      <Image source={BACKGROUND} style={StyleSheet.absoluteFill} resizeMode="cover" />
      <View style={styles.box}>
        <Animated.Image source={MARK} style={[styles.mark, markStyle]} resizeMode="contain" />
        <Animated.Image source={HEADSET} style={[styles.headset, headsetStyle]} resizeMode="contain" />
      </View>
      <Animated.Text style={[styles.label, labelStyle]} accessible={false}>
        SAC
      </Animated.Text>
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  overlay: { backgroundColor: INTRO_GRAY, alignItems: 'center', justifyContent: 'center', zIndex: 100 },
  box: { width: MARK_SIZE, height: MARK_SIZE, alignItems: 'center', justifyContent: 'center' },
  mark: { position: 'absolute', width: MARK_SIZE, height: MARK_SIZE },
  headset: { width: HEADSET_SIZE, height: HEADSET_SIZE },
  label: {
    position: 'absolute',
    top: '50%',
    marginTop: MARK_SIZE / 2 + 6,
    fontFamily: fonts.bold,
    fontSize: 20,
    letterSpacing: 1.5,
    color: colors.text,
  },
});
