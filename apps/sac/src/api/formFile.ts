import { File as LocalFile } from 'expo-file-system';
import { Platform } from 'react-native';
import type { UploadFile } from './client';

/**
 * Coloca uma foto do celular no FormData de um envio (ADR 0704).
 *
 * Desde o Expo SDK 58 o fetch do app é o do Expo (expo/fetch), e ele não aceita mais o objeto
 * {uri, name, type} do React Native: o envio parava antes de sair do celular com
 * "Unsupported FormDataPart implementation", e o app mostrava "Sem conexão". Isso vale no Expo Go
 * e no app instalado. Aqui a foto vai como uma parte com nome, tipo e bytes(), que o expo/fetch
 * lê do arquivo só na hora de enviar. No navegador (prévia web) vai como Blob.
 */
export async function appendFile(form: FormData, field: string, file: UploadFile): Promise<void> {
  if (Platform.OS === 'web') {
    const blob = await (await fetch(file.uri)).blob();
    form.append(field, blob, file.name);
    return;
  }
  form.append(field, filePart(file) as unknown as Blob);
}

/** A parte do arquivo como o expo/fetch espera: name e type vão no cabeçalho, bytes() é o conteúdo. */
export function filePart(file: UploadFile): { name: string; type: string; bytes: () => Promise<Uint8Array> } {
  return {
    name: file.name,
    type: file.type,
    bytes: async () => new Uint8Array(await new LocalFile(file.uri).arrayBuffer()),
  };
}
