import type { Place, PunchBrief } from '../api/ponto';

/**
 * Regras puras do app Connect Ponto (ADR 0697). A decisão de aceitar é sempre do servidor (TimeClockRules::evaluate);
 * aqui o app só avisa antes ("Você está no Residencial Alfa", "GPS fraco") para a pessoa não gastar uma tentativa.
 */

export const MAX_ACCURACY_M = 100;
export const MAX_TOLERANCE_M = 30;

export type Position = { latitude: number; longitude: number; accuracy: number | null; mocked: boolean };

export type Where =
  | { state: 'inside'; place: Place; distance: number }
  | { state: 'outside'; place: Place; distance: number }
  | { state: 'weak'; place: Place | null; distance: number | null }
  | { state: 'mocked' }
  | { state: 'no_place' }
  | { state: 'no_gps' };

/** Distância em metros (haversine), igual à do servidor. */
export function distance(lat1: number, lng1: number, lat2: number, lng2: number): number {
  const r = 6371000;
  const rad = (d: number) => (d * Math.PI) / 180;
  const dLat = rad(lat2 - lat1);
  const dLng = rad(lng2 - lng1);
  const a = Math.sin(dLat / 2) ** 2 + Math.cos(rad(lat1)) * Math.cos(rad(lat2)) * Math.sin(dLng / 2) ** 2;
  return 2 * r * Math.asin(Math.min(1, Math.sqrt(a)));
}

/** Onde a pessoa está agora em relação aos locais de trabalho. */
export function where(places: Place[], pos: Position | null): Where {
  if (places.length === 0) return { state: 'no_place' };
  if (!pos) return { state: 'no_gps' };
  if (pos.mocked) return { state: 'mocked' };
  let best: { place: Place; distance: number } | null = null;
  for (const place of places) {
    const d = distance(pos.latitude, pos.longitude, place.latitude, place.longitude);
    if (!best || d < best.distance) best = { place, distance: d };
  }
  if (!best) return { state: 'no_place' };
  if (pos.accuracy === null || pos.accuracy > MAX_ACCURACY_M) return { state: 'weak', place: best.place, distance: Math.round(best.distance) };
  const limit = best.place.radius_m + Math.min(pos.accuracy, MAX_TOLERANCE_M);
  return { state: best.distance <= limit ? 'inside' : 'outside', place: best.place, distance: Math.round(best.distance) };
}

export function whereText(w: Where): string {
  switch (w.state) {
    case 'inside':
      return `Você está no ${w.place.name}.`;
    case 'outside':
      return `Você está a ${meters(w.distance)} do ${w.place.name}. O ponto só vale no local de trabalho.`;
    case 'weak':
      return 'O GPS está fraco aqui. Chegue perto de uma janela ou use o QR code da portaria.';
    case 'mocked':
      return 'O celular está usando um local falso. Desligue o aplicativo de localização falsa para bater o ponto.';
    case 'no_place':
      return 'O seu local de trabalho ainda não está no mapa. Peça ao gestor para marcar o ponto do prédio.';
    case 'no_gps':
      return 'Não foi possível ler a localização. Ligue a localização do celular para este app.';
  }
}

export function meters(m: number): string {
  return m >= 1000 ? `${(m / 1000).toFixed(1).replace('.', ',')} km` : `${Math.round(m)} m`;
}

/** "08:02" na hora de Brasília, como o comprovante. */
export function hm(iso: string): string {
  const m = /T(\d{2}):(\d{2})/.exec(iso);
  return m ? `${m[1]}:${m[2]}` : '--:--';
}

/** Hora local do celular de um instante ISO (marcação guardada sem internet). */
export function localHm(iso: string): string {
  const d = new Date(iso);
  return Number.isNaN(d.getTime()) ? '--:--' : `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
}

/** "28/11/2026". */
export function dmy(iso: string): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso);
  return m ? `${m[3]}/${m[2]}/${m[1]}` : iso;
}

/** Entrada e saída de cada marcação do dia, na ordem (a primeira é entrada). */
export function kinds(punches: PunchBrief[]): ('Entrada' | 'Saída')[] {
  return punches.map((_, i) => (i % 2 === 0 ? 'Entrada' : 'Saída'));
}

/** Mês anterior ou seguinte ("2026-11" → "2026-10"). */
export function shiftMonth(month: string, delta: number): string {
  const [y, m] = month.split('-').map(Number);
  const d = new Date(Date.UTC(y, m - 1 + delta, 1));
  return `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}`;
}

/** Mês atual em Brasília (UTC-3, sem horário de verão). */
export function currentMonth(now: Date = new Date()): string {
  const br = new Date(now.getTime() - 3 * 3600 * 1000);
  return `${br.getUTCFullYear()}-${String(br.getUTCMonth() + 1).padStart(2, '0')}`;
}

/** Identificador da marcação para o servidor não gravar duas vezes a mesma (fila sem internet). */
export function uuid(random: () => number = Math.random): string {
  const hex = '0123456789abcdef';
  let out = '';
  for (let i = 0; i < 36; i++) {
    if (i === 8 || i === 13 || i === 18 || i === 23) out += '-';
    else if (i === 14) out += '4';
    else if (i === 19) out += hex[(Math.floor(random() * 16) & 0x3) | 0x8];
    else out += hex[Math.floor(random() * 16)];
  }
  return out;
}
