import type { Carrier, EntryKind } from '../api/portaria';

/** Regras puras do app Portaria (testadas em __tests__/portaria.test.ts). As mesmas do servidor (GatehouseAppAccess). */

/** Letras e números do código de ativação: sem 0/O e 1/I, que se confundem na leitura. */
const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

/** "abcd ef23" → "ABCD-EF23" enquanto digita (8 caracteres, traço no meio). */
export function formatCode(input: string): string {
  const clean = input
    .toUpperCase()
    .split('')
    .filter((c) => CODE_ALPHABET.includes(c))
    .join('')
    .slice(0, 8);
  return clean.length > 4 ? `${clean.slice(0, 4)}-${clean.slice(4)}` : clean;
}

export function isCompleteCode(code: string): boolean {
  return /^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/.test(code);
}

export const PIN_LENGTH = 4;

/** Teclado do PIN: acrescenta um dígito ou apaga o último. */
export function pinPress(pin: string, key: string): string {
  if (key === 'apagar') return pin.slice(0, -1);
  if (!/^\d$/.test(key) || pin.length >= PIN_LENGTH) return pin;
  return pin + key;
}

export const ENTRY_KINDS: { value: EntryKind; label: string }[] = [
  { value: 'visitante', label: 'Visitante' },
  { value: 'prestador', label: 'Prestador' },
  { value: 'entregador', label: 'Entregador' },
];

export function kindLabel(kind: string): string {
  return ENTRY_KINDS.find((k) => k.value === kind)?.label ?? (kind === 'morador' ? 'Morador' : kind);
}

export const CARRIERS: { value: Carrier; label: string }[] = [
  { value: 'correios', label: 'Correios' },
  { value: 'mercado_livre', label: 'Mercado Livre' },
  { value: 'amazon', label: 'Amazon' },
  { value: 'outra', label: 'Outra' },
];

export function carrierLabel(carrier: string): string {
  return CARRIERS.find((c) => c.value === carrier)?.label ?? 'Outra';
}

/** Placa no padrão antigo (ABC1234) ou Mercosul (ABC1D23): só letras e números, em maiúsculas. */
export function formatPlate(input: string): string {
  return input.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 7);
}

/** "há 3 dias" para encomenda parada; hoje e ontem por extenso. */
export function waitingText(days: number): string {
  if (days <= 0) return 'chegou hoje';
  if (days === 1) return 'desde ontem';
  return `há ${days} dias`;
}

/** Encomenda parada há 5 dias ou mais fica em destaque (lembrar o morador). */
export function isStale(days: number): boolean {
  return days >= 5;
}

/** "2026-11-28 14:05:00" → "14:05". */
export function timeOf(value: string | null | undefined): string {
  const m = /(\d{2}):(\d{2})/.exec(value ?? '');
  return m ? `${m[1]}:${m[2]}` : '';
}

/** Bom dia / Boa tarde / Boa noite, pela hora do aparelho. */
export function greeting(now: Date = new Date()): string {
  const h = now.getHours();
  if (h < 12) return 'Bom dia';
  if (h < 18) return 'Boa tarde';
  return 'Boa noite';
}

/** Primeiro nome do porteiro para o cumprimento. */
export function firstName(name: string): string {
  return name.trim().split(/\s+/)[0] ?? '';
}
