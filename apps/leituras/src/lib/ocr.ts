import { ImageManipulator, SaveFormat } from 'expo-image-manipulator';
import { Platform } from 'react-native';
import type { UploadFile } from '../api/client';

/**
 * Leitura dos números na foto (ADR 0695), no próprio celular: Vision no iPhone e ML Kit no Android, pelo
 * expo-text-extractor. Nada sai do aparelho para ler. O módulo nativo não existe no Expo Go: lá a leitura fica
 * desligada e a pessoa digita o número (o resto do app funciona igual).
 */
type Extractor = { isSupported: boolean; extractTextFromImage(uri: string): Promise<string[]> };

let extractor: Extractor | null | undefined;

function load(): Extractor | null {
  if (extractor !== undefined) return extractor;
  if (Platform.OS === 'web') return (extractor = null);
  try {
    // eslint-disable-next-line @typescript-eslint/no-require-imports
    const mod = require('expo-text-extractor') as Extractor;
    extractor = mod?.isSupported ? mod : null;
  } catch {
    extractor = null;
  }
  return extractor;
}

export function ocrAvailable(): boolean {
  return load() !== null;
}

/** Lado maior da foto enviada ao ERP. */
export const UPLOAD_SIDE = 1600;

/** Retângulo da moldura em frações da foto (0 a 1). */
export type Frame = { x: number; y: number; width: number; height: number };

/**
 * Moldura da tela levada para a foto. A câmera preenche a tela cortando as sobras (como "cover"), então a foto
 * tem mais imagem dos lados (ou em cima e embaixo) do que a pessoa vê. Regra pura.
 */
export function frameOnPhoto(view: { width: number; height: number }, photo: { width: number; height: number }, box: { x: number; y: number; width: number; height: number }, pad = 0.25): Frame {
  const scale = Math.max(view.width / photo.width, view.height / photo.height);
  const offX = (photo.width * scale - view.width) / 2;
  const offY = (photo.height * scale - view.height) / 2;
  const padX = box.width * pad;
  const padY = box.height * pad;
  const x = Math.max(0, (box.x - padX + offX) / scale);
  const y = Math.max(0, (box.y - padY + offY) / scale);
  const w = Math.min(photo.width - x, (box.width + 2 * padX) / scale);
  const h = Math.min(photo.height - y, (box.height + 2 * padY) / scale);
  return { x: x / photo.width, y: y / photo.height, width: w / photo.width, height: h / photo.height };
}

/** Lê os textos da parte da foto dentro da moldura. [] quando a leitura não está disponível ou falhou. */
export async function readFrame(uri: string, size: { width: number; height: number }, frame: Frame): Promise<string[]> {
  const mod = load();
  if (!mod) return [];
  try {
    const crop = ImageManipulator.manipulate(uri);
    crop.crop({
      originX: Math.round(frame.x * size.width),
      originY: Math.round(frame.y * size.height),
      width: Math.max(1, Math.round(frame.width * size.width)),
      height: Math.max(1, Math.round(frame.height * size.height)),
    });
    const image = await crop.renderAsync();
    const saved = await image.saveAsync({ format: SaveFormat.JPEG, compress: 0.95 });
    const texts = await mod.extractTextFromImage(saved.uri);
    // Lê também a foto inteira se o recorte não achou nada (moldura mal posicionada).
    return texts.length > 0 ? texts : await mod.extractTextFromImage(uri);
  } catch {
    return [];
  }
}

/** Reduz a foto para o envio; o servidor regrava a imagem e tira o EXIF. */
export async function shrinkForUpload(uri: string, size: { width: number; height: number }): Promise<UploadFile> {
  try {
    const context = ImageManipulator.manipulate(uri);
    if (Math.max(size.width, size.height) > UPLOAD_SIDE) {
      context.resize(size.width >= size.height ? { width: UPLOAD_SIDE } : { height: UPLOAD_SIDE });
    }
    const image = await context.renderAsync();
    const saved = await image.saveAsync({ compress: 0.8, format: SaveFormat.JPEG });
    return { uri: saved.uri, name: 'leitura.jpg', type: 'image/jpeg' };
  } catch {
    return { uri, name: 'leitura.jpg', type: 'image/jpeg' };
  }
}
