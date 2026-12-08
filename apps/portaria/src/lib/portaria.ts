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

/** Último número do rótulo: "Bloco 2 · Apto 104" é a unidade 104, não o bloco 2. */
function lastNumber(label: string): string | null {
  const all = (label ?? '').match(/\d+[A-Za-z]?/g);
  return all ? all[all.length - 1] : null;
}

/** "Apto 402" → "402"; "Bloco 2 · Apto 104" → "104"; sem número, as 3 primeiras letras. Vai no quadrado da unidade. */
export function unitShort(label: string): string {
  const m = lastNumber(label);
  if (m) return m;
  return (label ?? '').trim().slice(0, 3).toUpperCase();
}

/** O que sobra do rótulo sem o número da unidade: "Bloco A · Apto 104" → "Bloco A"; "Apto 402" → "". */
export function unitRest(label: string): string {
  return (label ?? '')
    .replace(/(apto\.?|apartamento|apt\.?|casa|sala|loja|unidade)?\s*\d+[A-Za-z]?\s*$/i, '')
    .replace(/[\s·,-]+$/, '')
    .trim();
}

/** Andar pela numeração da unidade (402 → "4º andar", 1201 → "12º andar"); térreo e sem número → "Outras". */
export function floorOf(label: string): { key: number; label: string } {
  const m = lastNumber(label);
  const n = m ? parseInt(m, 10) : NaN;
  if (!Number.isFinite(n) || n < 100) return { key: -1, label: 'Outras' };
  const floor = Math.floor(n / 100);
  return { key: floor, label: `${floor}º andar` };
}

/** Agrupa as unidades por andar, do mais alto para o mais baixo ("Outras" no fim). */
export function groupByFloor<T extends { label: string }>(items: T[]): { label: string; items: T[] }[] {
  const groups = new Map<number, { label: string; items: T[] }>();
  for (const item of items) {
    const f = floorOf(item.label);
    if (!groups.has(f.key)) groups.set(f.key, { label: f.label, items: [] });
    groups.get(f.key)!.items.push(item);
  }
  return [...groups.entries()].sort((a, b) => (a[0] === -1 ? 1 : b[0] === -1 ? -1 : b[0] - a[0])).map(([, g]) => g);
}

/** Iniciais do nome (José Raimundo Ferreira → "JR"). */
export function initials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  return ((parts[0]?.[0] ?? '') + (parts[1]?.[0] ?? '')).toUpperCase();
}

/** Quanto do turno já passou (0 a 1) e o tempo de turno ("4 h 20"). */
export function shiftProgress(startedAt: string, expiresAt: string, now: Date = new Date()): { ratio: number; elapsed: string } {
  const start = new Date(startedAt).getTime();
  const end = new Date(expiresAt).getTime();
  const t = now.getTime();
  if (!Number.isFinite(start) || !Number.isFinite(end) || end <= start) return { ratio: 0, elapsed: '' };
  const ratio = Math.min(1, Math.max(0, (t - start) / (end - start)));
  return { ratio, elapsed: duration(Math.max(0, t - start)) };
}

/** 6.000.000 ms → "1 h 40"; menos de uma hora → "35 min". */
export function duration(ms: number): string {
  const minutes = Math.floor(ms / 60000);
  const h = Math.floor(minutes / 60);
  const m = minutes % 60;
  if (h === 0) return `${m} min`;
  return m ? `${h} h ${String(m).padStart(2, '0')}` : `${h} h`;
}

/** Tempo no prédio de quem entrou às "08:40", até agora. */
export function timeInside(enteredTime: string, now: Date = new Date()): string {
  const m = /(\d{1,2}):(\d{2})/.exec(enteredTime ?? '');
  if (!m) return '';
  const entered = new Date(now);
  entered.setHours(Number(m[1]), Number(m[2]), 0, 0);
  const diff = now.getTime() - entered.getTime();
  return diff >= 0 ? duration(diff) : '';
}

/** Hora do aparelho em "10:20". */
export function nowTime(now: Date = new Date()): string {
  return `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
}

/** Assuntos prontos da ocorrência (o porteiro ainda pode escrever o seu). */
export const OCCURRENCE_TOPICS: { label: string; icon: 'volume-high' | 'car' | 'water' | 'swap-vertical' | 'ellipsis-horizontal' }[] = [
  { label: 'Barulho', icon: 'volume-high' },
  { label: 'Garagem e portão', icon: 'car' },
  { label: 'Vazamento', icon: 'water' },
  { label: 'Elevador', icon: 'swap-vertical' },
  { label: 'Outro', icon: 'ellipsis-horizontal' },
];

/** Ícone de cada transportadora no quadrado de escolher. */
export const CARRIER_ICONS: Record<Carrier, 'mail' | 'bag-handle' | 'cube' | 'ellipsis-horizontal'> = {
  correios: 'mail',
  mercado_livre: 'bag-handle',
  amazon: 'cube',
  outra: 'ellipsis-horizontal',
};
