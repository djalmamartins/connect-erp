import type { MonthDay, PunchBrief, Receipt } from '../api/ponto';
import { dmy, hm, localHm } from './clock';
import type { Waiting } from './queue';

/**
 * Regras puras do visual novo do Connect Ponto (ADR 0798). Só mostram: quem aceita, recusa ou soma horas de verdade
 * é o servidor (TimeClockRules). O total de hoje aqui é uma conta de olho, até a última batida.
 */

const WEEK = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];

/** "4h03"; menos de 1 hora = "45 min"; zero = "0 min". */
export function duration(minutes: number): string {
  const m = Math.max(0, Math.round(minutes));
  if (m < 60) return `${m} min`;
  return `${Math.floor(m / 60)}h${String(m % 60).padStart(2, '0')}`;
}

/** Minutos desde a meia-noite do "HH:MM" da marcação (a hora de Brasília que vem no ISO). */
function minutesOf(iso: string): number | null {
  const m = /T(\d{2}):(\d{2})/.exec(iso);
  return m ? Number(m[1]) * 60 + Number(m[2]) : null;
}

/**
 * Trabalhado hoje: soma dos pares Entrada → Saída; com a última entrada aberta, conta até agora (nowMinutes).
 * Marcações do celular sem internet entram pela hora do aparelho.
 */
export function workedToday(times: string[], nowMinutes: number): number {
  const mins = times.map(minutesOf).filter((m): m is number => m !== null);
  let total = 0;
  for (let i = 0; i < mins.length; i += 2) {
    const start = mins[i]!;
    const end = i + 1 < mins.length ? mins[i + 1]! : nowMinutes;
    if (end > start) total += end - start;
  }
  return total;
}

export type TimelineItem = { key: string; kind: 'Entrada' | 'Saída'; time: string; sub: string; state: 'done' | 'waiting' | 'refused' | 'next' };

function methodLabel(p: PunchBrief): string {
  return p.method === 'qr' ? 'QR da portaria' : p.method === 'adjustment' ? 'ajuste aprovado' : 'GPS';
}

/** Isoformato local "AAAA-MM-DDTHH:MM" da hora do aparelho, para a linha do tempo. */
function localIso(iso: string): string {
  return `T${localHm(iso)}`;
}

/**
 * Linha do tempo de hoje: as marcações que chegaram, as guardadas no celular (azul) e a próxima (tracejada).
 * Entrada e Saída se alternam, como no espelho do servidor.
 */
export function timeline(today: PunchBrief[], waiting: Waiting[]): TimelineItem[] {
  const sent = today.map((p) => ({ key: `p${p.id}`, at: p.punched_at, sub: `NSR ${p.nsr} · ${methodLabel(p)}${p.offline ? ' · sem internet' : ''}`, state: 'done' as const }));
  const held = waiting.map((w) => ({
    key: w.input.client_id,
    at: localIso(w.input.device_time ?? w.savedAt),
    sub: w.error ? w.error : 'guardada no celular · vai quando a internet voltar',
    state: (w.error ? 'refused' : 'waiting') as 'refused' | 'waiting',
  }));
  // A recusada não conta na alternância (o servidor não gravou); fica com o rótulo da vez em que foi tentada.
  let n = 0;
  const items: TimelineItem[] = [...sent, ...held].map((i) => {
    const kind = n % 2 === 0 ? 'Entrada' : 'Saída';
    if (i.state !== 'refused') n++;
    return { key: i.key, kind, time: hm(i.at), sub: i.sub, state: i.state };
  });
  items.push({ key: 'next', kind: n % 2 === 0 ? 'Entrada' : 'Saída', time: '—', sub: 'a próxima', state: 'next' });
  return items;
}

/** "seg 07/12" a partir de "2026-12-07". */
export function shortDay(date: string): string {
  const d = new Date(`${date.slice(0, 10)}T12:00:00Z`);
  return `${WEEK[d.getUTCDay()]} ${dmy(date).slice(0, 5)}`;
}

/** Dia do mês e dia da semana ("07", "seg"). */
export function dayParts(date: string): { day: string; week: string } {
  const d = new Date(`${date.slice(0, 10)}T12:00:00Z`);
  return { day: date.slice(8, 10), week: WEEK[d.getUTCDay()]! };
}

/** Altura de cada barrinha do mês (0 a 1), uma por dia até hoje; 8h = cheia. */
export function monthBars(days: MonthDay[], month: string, lastDay: number): { day: number; ratio: number; incomplete: boolean }[] {
  const byDay = new Map(days.map((d) => [Number(d.date.slice(8, 10)), d]));
  const out: { day: number; ratio: number; incomplete: boolean }[] = [];
  for (let day = 1; day <= lastDay; day++) {
    const d = byDay.get(day);
    out.push({ day, ratio: d ? Math.min(1, d.minutes / 480) : 0, incomplete: !!d?.incomplete });
  }
  void month;
  return out;
}

/** Último dia a mostrar nas barrinhas: hoje no mês atual; o fim do mês nos anteriores. */
export function lastDayOf(month: string, current: string, today: number): number {
  if (month === current) return today;
  const [y, m] = month.split('-').map(Number);
  return new Date(Date.UTC(y!, m!, 0)).getUTCDate();
}

/** Comprovantes separados por dia, na ordem em que vieram (mais novo primeiro). */
export function groupByDay(receipts: Receipt[]): { date: string; items: Receipt[] }[] {
  const groups: { date: string; items: Receipt[] }[] = [];
  for (const r of receipts) {
    const date = r.punched_at.slice(0, 10);
    const last = groups[groups.length - 1];
    if (last && last.date === date) last.items.push(r);
    else groups.push({ date, items: [r] });
  }
  return groups;
}

/** Entrada ou Saída de cada comprovante: a ordem do dia (o mais cedo é a entrada). */
export function receiptKinds(items: Receipt[]): Map<number, 'Entrada' | 'Saída'> {
  const sorted = [...items].sort((a, b) => a.punched_at.localeCompare(b.punched_at));
  const out = new Map<number, 'Entrada' | 'Saída'>();
  sorted.forEach((r, i) => out.set(r.id, i % 2 === 0 ? 'Entrada' : 'Saída'));
  return out;
}

/** Busca nos comprovantes: "04/12", "0412", "1199" (NSR) ou o nome do local. */
export function matchReceipt(r: Receipt, query: string): boolean {
  const q = query.trim().toLowerCase();
  if (!q) return true;
  const digits = q.replace(/\D/g, '');
  const day = dmy(r.punched_at);
  if (digits && (String(r.nsr).includes(digits) || day.replace(/\D/g, '').includes(digits))) return true;
  return (r.place ?? '').toLowerCase().includes(q) || day.includes(q);
}

/** Texto do comprovante para compartilhar (WhatsApp, e-mail): os mesmos campos da tela. */
export function receiptText(r: Receipt, kind?: string): string {
  const method = r.method === 'qr' ? 'QR code da portaria' : r.method === 'adjustment' ? 'Ajuste aprovado' : 'Localização (GPS)';
  return [
    `Comprovante de ponto${kind ? ` · ${kind}` : ''}`,
    `${dmy(r.punched_at)} às ${hm(r.punched_at)} · NSR ${r.nsr}`,
    `Local: ${r.place ?? '—'} (${method}${r.offline ? ', sem internet' : ''})`,
    `Pessoa: ${r.worker.name} · CPF ${r.worker.document_masked}`,
    `Empregador: ${r.employer.name}${r.employer.document ? ` · ${r.employer.document}` : ''}`,
    ...(r.employer.address ? [`Endereço: ${r.employer.address}`] : []),
    `Código de conferência: ${r.code}`,
  ].join('\n');
}

/** Os últimos dias (hoje para trás) para o pedido de ajuste, com o que foi batido em cada um. */
export function adjustDays(days: MonthDay[], todayIso: string, count = 6): { date: string; punches: PunchBrief[]; incomplete: boolean }[] {
  const byDate = new Map(days.map((d) => [d.date, d]));
  const out: { date: string; punches: PunchBrief[]; incomplete: boolean }[] = [];
  const base = new Date(`${todayIso}T12:00:00Z`);
  for (let i = 0; i < count; i++) {
    const d = new Date(base.getTime() - i * 86400000);
    const date = d.toISOString().slice(0, 10);
    const day = byDate.get(date);
    out.push({ date, punches: day?.punches ?? [], incomplete: !!day?.incomplete });
  }
  return out;
}

/** Como a marcação pedida entra no dia: Entrada ou Saída, pela posição da hora entre as que já existem. */
export function adjustKind(punches: PunchBrief[], time: string): 'Entrada' | 'Saída' {
  const before = punches.filter((p) => hm(p.punched_at) < time).length;
  return before % 2 === 0 ? 'Entrada' : 'Saída';
}

/** Motivos prontos do pedido de ajuste. */
export const REASONS = ['Celular sem bateria', 'Esqueci de bater', 'Sem sinal no prédio', 'Bati na hora errada'];
