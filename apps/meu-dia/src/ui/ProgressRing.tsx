import type { ReactNode } from 'react';
import { StyleSheet, View } from 'react-native';

/**
 * Anel de andamento (ADR 0797), sem biblioteca de desenho: duas metades recortadas, cada uma com um círculo de borda
 * pintada em dois lados (meia volta) que gira até a parte feita. Funciona igual no iPhone, no Android e na web.
 */
export function ProgressRing({
  size,
  width,
  percent,
  color,
  track,
  children,
}: {
  size: number;
  width: number;
  /** 0 a 100. */
  percent: number;
  color: string;
  track: string;
  children?: ReactNode;
}) {
  const p = Math.max(0, Math.min(100, percent)) / 100;
  const half = size / 2;
  const arc = { width: size, height: size, borderRadius: half, borderWidth: width, borderColor: 'transparent', borderTopColor: color, borderRightColor: color };
  // Metade direita: de 0 a 50%. Girando 45° a meia volta pintada cobre a direita inteira.
  const right = -135 + Math.min(p, 0.5) * 360;
  // Metade esquerda: de 50 a 100%.
  const left = 45 + Math.max(0, p - 0.5) * 360;
  return (
    <View style={{ width: size, height: size }} accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
      <View style={[StyleSheet.absoluteFill, { borderRadius: half, borderWidth: width, borderColor: track }]} />
      {p > 0 ? (
        <View style={{ position: 'absolute', top: 0, left: half, width: half, height: size, overflow: 'hidden' }}>
          <View style={[arc, { position: 'absolute', left: -half, transform: [{ rotate: `${right}deg` }] }]} />
        </View>
      ) : null}
      {p > 0.5 ? (
        <View style={{ position: 'absolute', top: 0, left: 0, width: half, height: size, overflow: 'hidden' }}>
          <View style={[arc, { position: 'absolute', left: 0, transform: [{ rotate: `${left}deg` }] }]} />
        </View>
      ) : null}
      <View style={[StyleSheet.absoluteFill, styles.center]}>{children}</View>
    </View>
  );
}

const styles = StyleSheet.create({
  center: { alignItems: 'center', justifyContent: 'center' },
});
