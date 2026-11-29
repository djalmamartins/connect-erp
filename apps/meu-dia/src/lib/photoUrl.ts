/**
 * Endereço da foto do perfil que o celular consegue abrir (ADR 0704).
 *
 * A API manda a miniatura com o endereço do servidor que ela enxerga. No laboratório isso é
 * "http://localhost/storage/..." (a ponte do celular chega ao Docker como localhost), e o iPhone
 * não acha esse endereço: a foto não abria e ficavam as iniciais. Quando o endereço é do
 * laboratório (localhost, 127.0.0.1 ou *.lab), o app pede a mesma imagem ao servidor que já usa
 * para a API. Em produção o endereço vem público e fica como está.
 */
export function photoUrl(photo: string | null | undefined, apiBase: string): string | null {
  const value = (photo ?? '').trim();
  if (value === '') return null;
  const base = apiBase.replace(/\/+$/, '');
  if (value.startsWith('/')) return base + value;
  const match = /^https?:\/\/([^/:]+)(?::\d+)?(\/.*)?$/i.exec(value);
  if (!match) return value;
  const host = match[1]!.toLowerCase();
  const local = host === 'localhost' || host === '127.0.0.1' || host.endsWith('.lab');
  return local ? base + (match[2] ?? '/') : value;
}
