import { useEffect, useState } from 'react';
import { Image, StyleSheet, Text, View } from 'react-native';
import { apiBaseUrl } from '../config';
import { initials } from '../lib/format';
import { photoUrl } from '../lib/photoUrl';
import { colors, fonts } from '../theme';

/**
 * Avatar único da pessoa (ADR 0699): a foto do perfil (campo photo da API) ou as iniciais
 * quando não há foto ou ela não abre. O mesmo círculo do ERP, do Studio e do Help Desk.
 */
export function PersonAvatar({ name, photo, size = 44 }: { name: string | null | undefined; photo?: string | null; size?: number }) {
  const [failed, setFailed] = useState(false);
  useEffect(() => setFailed(false), [photo]);
  const box = { width: size, height: size, borderRadius: size / 2 };
  const src = photoUrl(photo, apiBaseUrl());
  const showPhoto = !!src && !failed;
  return (
    <View style={[styles.ring, box]} accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
      {showPhoto ? (
        <Image source={{ uri: src! }} style={[StyleSheet.absoluteFill, { borderRadius: size / 2 }]} onError={() => setFailed(true)} accessibilityIgnoresInvertColors />
      ) : (
        <Text style={[styles.text, { fontSize: Math.max(9, Math.round(size * 0.38)) }]}>{initials(name)}</Text>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  ring: { backgroundColor: colors.sidebar, alignItems: 'center', justifyContent: 'center', overflow: 'hidden' },
  text: { fontFamily: fonts.bold, color: colors.sidebarInk },
});
