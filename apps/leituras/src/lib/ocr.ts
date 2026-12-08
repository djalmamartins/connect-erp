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

/**
 * Lê os textos da parte da foto dentro da moldura. [] quando a leitura não está disponível ou falhou.
 * wholeIfEmpty: lê a foto inteira se o recorte não achou nada (na foto tirada pelo botão; a leitura ao mirar não,
 * para não pegar outros números da parede).
 */
export async function readFrame(uri: string, size: { width: number; height: number }, frame: Frame, wholeIfEmpty = true): Promise<string[]> {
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
    return texts.length > 0 || !wholeIfEmpty ? texts : await mod.extractTextFromImage(uri);
  } catch {
    return [];
  }
}

/** Lado da foto quadrada guardada com a leitura (ADR 0784): só o relógio, pequena para economizar espaço. */
export const SQUARE_SIDE = 900;

/**
 * Recorta a foto no quadrado verde da câmera e reduz para SQUARE_SIDE (ADR 0784). A foto inteira de 12 MP vira um
 * JPEG de ~100 KB só com o relógio. Se o recorte falhar, devolve a foto como veio (o envio ainda reduz).
 */
export async function cropToFrame(uri: string, size: { width: number; height: number }, frame: Frame, side = SQUARE_SIDE): Promise<{ uri: string; width: number; height: number; cropped: boolean }> {
  try {
    const width = Math.max(1, Math.round(frame.width * size.width));
    const height = Math.max(1, Math.round(frame.height * size.height));
    const context = ImageManipulator.manipulate(uri);
    context.crop({ originX: Math.round(frame.x * size.width), originY: Math.round(frame.y * size.height), width, height });
    const scale = Math.min(1, side / Math.max(width, height));
    if (scale < 1) context.resize({ width: Math.round(width * scale), height: Math.round(height * scale) });
    const image = await context.renderAsync();
    const saved = await image.saveAsync({ format: SaveFormat.JPEG, compress: 0.8 });
    return { uri: saved.uri, width: saved.width, height: saved.height, cropped: true };
  } catch {
    return { uri, width: size.width, height: size.height, cropped: false };
  }
}

/** Quadrado do relógio na tela (regra pura): lado = largura da faixa dos números, centrado nela, sem sair da tela. */
export function squareAround(view: { width: number; height: number }, band: { x: number; y: number; width: number; height: number }): { x: number; y: number; width: number; height: number } {
  const side = Math.min(band.width, view.width, view.height);
  const y = Math.min(Math.max(0, band.y + band.height / 2 - side / 2), Math.max(0, view.height - side));
  return { x: (view.width - side) / 2, y, width: side, height: side };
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
