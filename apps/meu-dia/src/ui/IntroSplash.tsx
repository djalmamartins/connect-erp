import { useEffect, useRef } from 'react';
import { AccessibilityInfo, Animated, Easing, Image, StyleSheet } from 'react-native';
import { FRAME_COUNT, FRAME_SIZE, FRAME_SHEET, frameSteps } from '../lib/introFrames';
import { colors, fonts } from '../theme';

const BACKGROUND = require('../../assets/intro-background.jpg');
const FRAMES = require('../../assets/intro-check-frames.png');

export const INTRO_BLUE = '#1b4d8c';

/**
 * Abertura do Meu Dia: no azul com o floral da Connect, a logo vira o check como no aviso de
 * "Salvo" do ERP, aparece "Meu Dia" e a tela some revelando o app. Dura cerca de 2,8 s; com
 * "Reduzir movimento" ligado no aparelho mostra só o check e esmaece.
 */
export function IntroSplash({ onReady, onDone }: { onReady?: () => void; onDone: () => void }) {
  const frame = useRef(new Animated.Value(0)).current;
  const pulse = useRef(new Animated.Value(0)).current;
  const label = useRef(new Animated.Value(0)).current;
  const exit = useRef(new Animated.Value(0)).current;

  useEffect(() => {
    let alive = true;
    AccessibilityInfo.isReduceMotionEnabled()
      .catch(() => false)
      .then((reduce) => {
        if (!alive) return;
        const fade = (value: Animated.Value, duration: number) =>
          Animated.timing(value, { toValue: 1, duration, easing: Easing.out(Easing.cubic), useNativeDriver: true });
        const last = FRAME_COUNT - 1;
        const sequence = reduce
          ? Animated.sequence([
              Animated.timing(frame, { toValue: last, duration: 0, useNativeDriver: true }),
              fade(label, 1),
              Animated.delay(600),
              fade(exit, 250),
            ])
          : Animated.sequence([
              Animated.timing(frame, { toValue: last, duration: (last * 1000) / FRAME_SHEET.fps, easing: Easing.linear, useNativeDriver: true }),
              Animated.parallel([fade(pulse, 300), fade(label, 350)]),
              Animated.delay(450),
              Animated.timing(exit, { toValue: 1, duration: 350, easing: Easing.in(Easing.cubic), useNativeDriver: true }),
            ]);
        sequence.start(({ finished }) => {
          if (finished && alive) onDone();
        });
      });
    return () => {
      alive = false;
    };
  }, [exit, frame, label, onDone, pulse]);

  const sheetStyle = {
    transform: [{ translateX: frame.interpolate(frameSteps('x')) }, { translateY: frame.interpolate(frameSteps('y')) }],
  };
  const markStyle = {
    transform: [{ scale: pulse.interpolate({ inputRange: [0, 0.45, 1], outputRange: [1, 1.06, 1] }) }],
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
      accessibilityLabel="Meu Dia Connect"
      pointerEvents="none"
    >
      <Image source={BACKGROUND} style={StyleSheet.absoluteFill} resizeMode="cover" />
      <Animated.View style={[styles.window, markStyle]}>
        <Animated.Image source={FRAMES} style={[styles.sheet, sheetStyle]} />
      </Animated.View>
      <Animated.Text style={[styles.label, labelStyle]} accessible={false}>Meu Dia</Animated.Text>
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  overlay: { backgroundColor: INTRO_BLUE, alignItems: 'center', justifyContent: 'center', zIndex: 100 },
  window: { width: FRAME_SIZE, height: FRAME_SIZE, overflow: 'hidden' },
  sheet: { width: FRAME_SIZE * FRAME_SHEET.cols, height: FRAME_SIZE * FRAME_SHEET.rows },
  label: { position: 'absolute', top: '50%', marginTop: FRAME_SIZE / 2 - 18, fontFamily: fonts.semibold, fontSize: 18, color: colors.onBrand },
});

