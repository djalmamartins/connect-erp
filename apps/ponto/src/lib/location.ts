import * as Location from 'expo-location';
import type { Position } from './clock';

/**
 * Posição na hora de bater o ponto. O Android informa quando a posição vem de um app de local falso (mocked); o
 * servidor recusa essa marcação. null se a pessoa negar a permissão ou não houver sinal em 12 s.
 */
export async function currentPosition(): Promise<Position | null> {
  try {
    const { status } = await Location.requestForegroundPermissionsAsync();
    if (status !== 'granted') return null;
    const pos = await Promise.race([
      Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Highest }),
      new Promise<null>((resolve) => setTimeout(() => resolve(null), 12000)),
    ]);
    if (!pos) return null;
    return {
      latitude: pos.coords.latitude,
      longitude: pos.coords.longitude,
      accuracy: pos.coords.accuracy ?? null,
      mocked: pos.mocked === true,
    };
  } catch {
    return null;
  }
}
