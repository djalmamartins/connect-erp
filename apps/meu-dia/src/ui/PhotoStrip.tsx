import Ionicons from '@expo/vector-icons/Ionicons';
import { useState } from 'react';
import { Image, type ImageStyle, type ImageURISource, Modal, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useProtectedImage } from '../lib/protectedImage';
import { colors, fonts, radius, space } from '../theme';

/**
 * Miniaturas das fotos do item da vistoria (ADR 0674). Tocar abre a foto na tela inteira; o X fecha.
 * As imagens vêm do GET /inspections/{id}/photos/{photo} com o token do app no cabeçalho.
 * Com onRemove (vistoria em andamento), a foto aberta tem o botão "Remover foto" (ADR 0675): a tela inteira fecha
 * antes, porque o iPhone não abre a confirmação por cima de outra janela que está fechando.
 */
export function PhotoStrip({ sources, label, onRemove }: { sources: ImageURISource[]; label: string; onRemove?: (index: number) => void }) {
  const [open, setOpen] = useState<number | null>(null);
  const insets = useSafeAreaInsets();
  if (sources.length === 0) return null;
  const shown = open !== null ? sources[open] : null;
  return (
    <>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.row}>
        {sources.map((source, i) => (
          <Pressable
            key={source.uri ?? i}
            onPress={() => setOpen(i)}
            accessibilityRole="imagebutton"
            accessibilityLabel={`Ver a foto ${i + 1} de ${sources.length} de ${label}`}
          >
            <ProtectedPhoto source={source} style={styles.thumb} resizeMode="cover" />
          </Pressable>
        ))}
      </ScrollView>
      <Modal visible={shown !== null} animationType="fade" transparent={false} onRequestClose={() => setOpen(null)} supportedOrientations={['portrait', 'landscape']}>
        <View style={styles.viewer}>
          {shown ? <ProtectedPhoto source={shown} style={styles.full} resizeMode="contain" accessibilityLabel={`Foto de ${label}`} /> : null}
          <Pressable
            onPress={() => setOpen(null)}
            style={[styles.close, { top: insets.top + space[2] }]}
            accessibilityRole="button"
            accessibilityLabel="Fechar a foto"
            hitSlop={12}
          >
            <Ionicons name="close" size={26} color="#fff" />
          </Pressable>
          {onRemove && open !== null ? (
            <Pressable
              onPress={() => {
                const index = open;
                setOpen(null);
                setTimeout(() => onRemove(index), 350);
              }}
              style={[styles.remove, { bottom: insets.bottom + space[4] }]}
              accessibilityRole="button"
              accessibilityLabel="Remover esta foto"
            >
              <Ionicons name="trash-outline" size={20} color="#fff" />
              <Text style={styles.removeText}>Remover foto</Text>
            </Pressable>
          ) : null}
        </View>
      </Modal>
    </>
  );
}

/**
 * A foto vem do GET /inspections/{id}/photos/{photo} com o token no cabeçalho. No Android o <Image> não manda
 * esse cabeçalho (401, quadrado vazio), então a foto é baixada com o token antes e aberta do cache (ADR 0775).
 */
function ProtectedPhoto({ source, style, resizeMode, accessibilityLabel }: { source: ImageURISource; style: ImageStyle; resizeMode: 'cover' | 'contain'; accessibilityLabel?: string }) {
  const photo = useProtectedImage(source.uri ? { uri: source.uri, headers: source.headers } : null);
  if (!photo.source) {
    return (
      <View style={[style, styles.placeholder]} accessibilityLabel={accessibilityLabel}>
        <Ionicons name={photo.failed ? 'image-outline' : 'hourglass-outline'} size={20} color={colors.muted} />
      </View>
    );
  }
  return <Image source={photo.source} style={style} resizeMode={resizeMode} accessibilityLabel={accessibilityLabel} />;
}

const styles = StyleSheet.create({
  placeholder: { alignItems: 'center', justifyContent: 'center', backgroundColor: colors.brandSoft },
  row: { gap: space[2], paddingTop: space[2] },
  thumb: { width: 72, height: 72, borderRadius: radius.md, backgroundColor: colors.brandSoft },
  viewer: { flex: 1, backgroundColor: '#000', alignItems: 'center', justifyContent: 'center' },
  full: { width: '100%', height: '100%' },
  remove: { position: 'absolute', alignSelf: 'center', flexDirection: 'row', alignItems: 'center', gap: space[2], minHeight: 44, paddingHorizontal: space[4], borderRadius: radius.pill, backgroundColor: colors.danger },
  removeText: { fontFamily: fonts.semibold, fontSize: 15, color: '#fff' },
  close: { position: 'absolute', right: space[4], width: 44, height: 44, borderRadius: 22, backgroundColor: 'rgba(255,255,255,0.18)', alignItems: 'center', justifyContent: 'center' },
});
