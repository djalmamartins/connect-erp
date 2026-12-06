/**
 * Regras puras das leituras no celular (ADR 0695): número digitado ou lido na foto, consumo, o que foge do normal
 * (as mesmas regras da Conferência das leituras do ERP, ADR 0220) e qual é o próximo relógio.
 */
import type { Issue, Kind, Meter } from '../api/leituras';

export const KIND_LABEL: Record<Kind, string> = { agua: 'Água', gas: 'Gás', energia: 'Energia' };
export const KIND_METER: Record<Kind, string> = { agua: 'Hidrômetro', gas: 'Medidor de gás', energia: 'Medidor de energia' };

/** Fator da Conferência: consumo acima de 2× a média ou abaixo da metade. */
export const FACTOR = 2;

/** "1234,567" ou "1234.567" → 1234.567 (até 9 dígitos inteiros e 3 decimais, como o servidor aceita). null se inválido. */
export function parseReading(text: string): number | null {
  const value = text.trim();
  if (!/^\d{1,9}([.,]\d{1,3})?$/.test(value)) return null;
  return Math.round(Number(value.replace(',', '.')) * 1000) / 1000;
}

/** 1234.5 → "1.234,5"; até 3 casas, sem zeros sobrando no fim. */
export function formatReading(value: number | null | undefined, maxDecimals = 3): string {
  if (value === null || value === undefined || !Number.isFinite(value)) return '—';
  const fixed = value.toFixed(maxDecimals).replace(/0+$/, '').replace(/\.$/, '');
  const [int, dec] = fixed.split('.');
  const grouped = int.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  return dec ? `${grouped},${dec}` : grouped;
}

/**
 * Casas depois da vírgula que o app põe sozinho ao digitar (ADR 0784): água e gás em m³ com os 3 dígitos vermelhos
 * (litros); energia em kWh fica sem vírgula automática (a pessoa digita a vírgula se o medidor tiver decimal).
 */
export const AUTO_DECIMALS: Record<Kind, number> = { agua: 3, gas: 3, energia: 0 };

/**
 * Máscara da leitura enquanto digita (ADR 0784). Com casas automáticas, só algarismos: a vírgula entra sozinha antes
 * dos últimos `decimals` (como valor em dinheiro): "1" → "0,001", "1234567" → "1234,567". Zeros à esquerda saem;
 * apagar tudo deixa o campo vazio. Sem casas automáticas (energia), aceita algarismos e uma vírgula, como antes.
 */
export function maskReading(text: string, decimals: number): string {
  if (decimals <= 0) {
    return text.replace(/[^\d.,]/g, '').replace(/\./g, ',').replace(/(,.*),/g, '$1').slice(0, 13);
  }
  const digits = text.replace(/\D/g, '').replace(/^0+/, '').slice(0, 9 + decimals);
  if (digits === '') return '';
  const padded = digits.padStart(decimals + 1, '0');
  return `${padded.slice(0, -decimals)},${padded.slice(-decimals)}`;
}

/** Número para o campo, já na máscara do tipo: 1234.5 → "1234,500" (água/gás) ou "1234,5" (energia). */
export function toMaskedInput(value: number | null | undefined, decimals: number): string {
  if (value === null || value === undefined || !Number.isFinite(value)) return '';
  if (decimals <= 0) return toInput(value);
  if (value === 0) return `0,${'0'.repeat(decimals)}`;
  return maskReading(value.toFixed(decimals), decimals);
}

/** Número para o campo de edição: 1234.5 → "1234,5". */
export function toInput(value: number | null | undefined): string {
  if (value === null || value === undefined || !Number.isFinite(value)) return '';
  return value.toFixed(3).replace(/0+$/, '').replace(/\.$/, '').replace('.', ',');
}

export function consumption(previous: number, reading: number): number {
  return Math.round((reading - previous) * 1000) / 1000;
}

export type Check =
  | { kind: 'ok'; average: number | null }
  | { kind: 'negative' }
  | { kind: Exclude<Issue, 'sequence_break'>; average: number | null; ratio: number | null };

/** Como a Conferência das leituras vai ver este consumo. */
export function checkConsumption(value: number, average: number | null, factor = FACTOR): Check {
  if (value < 0) return { kind: 'negative' };
  if (value === 0) return { kind: 'zero', average, ratio: null };
  if (average === null || average <= 0) return { kind: 'ok', average };
  const ratio = Math.round((value / average) * 100) / 100;
  if (ratio > factor) return { kind: 'spike', average, ratio };
  if (ratio < 1 / factor) return { kind: 'drop', average, ratio };
  return { kind: 'ok', average };
}

export const ISSUE_LABEL: Record<Issue, string> = {
  spike: 'acima da média',
  drop: 'abaixo da média',
  zero: 'consumo zero',
  sequence_break: 'fora da sequência',
};

/** Rótulo curto da etiqueta: "3× a média", "consumo zero"... */
export function issueTag(issue: Issue, consumptionValue: number | null, average: number | null): string {
  if (issue === 'spike' && consumptionValue !== null && average) {
    return `${formatReading(Math.round((consumptionValue / average) * 10) / 10, 1)}× a média`;
  }
  return ISSUE_LABEL[issue];
}

/* ------------------------------------------------------------------ leitura dos números na foto */

/** Letras que a leitura de texto confunde com números no visor do relógio. */
const LOOKALIKE: Record<string, string> = { O: '0', o: '0', D: '0', Q: '0', I: '1', l: '1', '|': '1', i: '1', Z: '2', z: '2', S: '5', s: '5', G: '6', b: '6', B: '8', g: '9', q: '9' };

/**
 * Sequências de algarismos nos textos lidos na foto. Junta algarismos separados por espaço ("0 1 2 3 4"), troca as
 * letras parecidas só quando estão coladas em algarismos e guarda a vírgula/ponto quando há um.
 */
export function digitRuns(texts: string[]): string[] {
  const runs: string[] = [];
  for (const text of texts) {
    for (const line of text.split(/\r?\n/)) {
      const fixed = line.replace(/[OoDQIl|iZzSsGbBgq]/g, (ch, at: number, all: string) => {
        const isDigit = (i: number) => /\d/.test(all[i] ?? '');
        const near = isDigit(at - 1) || isDigit(at + 1) || (all[at - 1] === ' ' && isDigit(at - 2)) || (all[at + 1] === ' ' && isDigit(at + 2));
        return near ? LOOKALIKE[ch] : ch;
      });
      const joined = fixed.replace(/(\d)\s+(?=\d)/g, '$1');
      for (const m of joined.matchAll(/\d+(?:[.,]\d+)?/g)) {
        if (m[0].replace(/\D/g, '').length >= 3) runs.push(m[0]);
      }
    }
  }
  return runs;
}

/** Leituras possíveis de uma sequência: com vírgula, ela vale; sem, de 0 a 3 casas decimais (os algarismos vermelhos). */
export function candidates(run: string): { value: number; decimals: number }[] {
  const sep = /[.,]/.exec(run);
  if (sep) {
    const [int, dec] = run.split(/[.,]/);
    if (int.length > 9 || dec.length > 3) return [];
    return [{ value: Number(`${int}.${dec}`), decimals: dec.length }];
  }
  const out: { value: number; decimals: number }[] = [];
  for (let d = 0; d <= 3 && d < run.length; d++) {
    const int = run.slice(0, run.length - d);
    if (int.length > 9) continue;
    out.push({ value: Number(d ? `${int}.${run.slice(run.length - d)}` : int), decimals: d });
  }
  return out;
}

export type OcrGuess = { value: number | null; runs: string[] };

/**
 * Escolhe, entre o que foi lido na foto, a leitura mais provável: não pode ser menor que a anterior e, entre as que
 * sobram, ganha o consumo mais perto da média da unidade (sem média, o menor consumo). Nada serve = null, e a
 * pessoa digita.
 */
export function guessReading(texts: string[], previous: number, average: number | null): OcrGuess {
  const runs = digitRuns(texts);
  let best: { value: number; score: number } | null = null;
  for (const run of runs) {
    for (const c of candidates(run)) {
      const used = consumption(previous, c.value);
      if (used < 0) continue;
      const expected = average !== null && average > 0 ? average : null;
      const deviation = expected !== null ? Math.abs(used - expected) / expected : used / Math.max(previous * 0.05, 10);
      const score = deviation + c.decimals * 0.001;
      if (best === null || score < best.score) best = { value: c.value, score };
    }
  }
  // Consumo mais de 20× a média (ou 20 vezes 5% da leitura) é quase certo número errado (como o nº de série).
  return { value: best !== null && best.score <= 20 ? best.value : null, runs };
}

/* ------------------------------------------------------------------ ordem dos relógios */

export function meterKey(meterId: number, competence: string): string {
  return `${meterId}:${competence}`;
}

export type MeterState = 'done' | 'pending' | 'failed' | 'skipped' | 'todo';

const KIND_ORDER: Record<Kind, number> = { agua: 0, gas: 1, energia: 2 };

/**
 * Ordem do prédio (ADR 0788): unidade por unidade ("101", "102", "201"... com número em ordem natural),
 * e dentro da unidade água, gás e energia. Relógio sem unidade (da área comum) vai no fim. Regra pura.
 */
export function byUnit(meters: Meter[]): Meter[] {
  const label = (m: Meter) => m.unit_label || `~${m.number}`;
  return [...meters].sort(
    (a, b) =>
      Number(a.unit_id === null) - Number(b.unit_id === null) ||
      label(a).localeCompare(label(b), 'pt-BR', { numeric: true, sensitivity: 'base' }) ||
      (a.unit_id ?? 0) - (b.unit_id ?? 0) ||
      KIND_ORDER[a.kind] - KIND_ORDER[b.kind] ||
      a.number.localeCompare(b.number, 'pt-BR', { numeric: true }),
  );
}

/** Os outros relógios da mesma unidade (água e gás do 101), na ordem do caminho. */
export function unitSiblings(meters: Meter[], current: Meter): Meter[] {
  if (current.unit_id === null) return [current];
  return byUnit(meters.filter((m) => m.unit_id === current.unit_id));
}

export type UnitGroup = { key: string; label: string; meters: Meter[] };

/**
 * Relógios agrupados por unidade para a pessoa escolher qual ler (ADR 0788): "up" do térreo para cima (101, 102,
 * 201... 1001), "down" do alto para baixo (1001... 101), para quem começa no último andar e desce a escada. Dentro da
 * unidade, água, gás e energia. Área comum (sem unidade) no fim, um grupo por relógio. Regra pura.
 */
export function groupByUnit(meters: Meter[], order: 'up' | 'down' = 'up'): UnitGroup[] {
  const groups: UnitGroup[] = [];
  for (const m of byUnit(meters)) {
    const key = m.unit_id !== null ? `u${m.unit_id}` : `m${m.meter_id}`;
    const last = groups[groups.length - 1];
    if (last && last.key === key) last.meters.push(m);
    else groups.push({ key, label: m.unit_label || `Área comum · ${m.number}`, meters: [m] });
  }
  if (order === 'down') {
    const units = groups.filter((g) => g.key.startsWith('u')).reverse();
    return [...units, ...groups.filter((g) => g.key.startsWith('m'))];
  }
  return groups;
}

/**
 * Nome curto da unidade para o quadrado da lista (ADR 0788): "A - 101" → { main: "101", sub: "A" };
 * "Bloco A · Apto 103" → { main: "103", sub: "Bloco A" }; "Casa 3" fica inteiro. Regra pura.
 */
export function shortUnit(label: string): { main: string; sub: string } {
  const parts = label.split(/\s+[·-]\s+/).map((p) => p.trim()).filter(Boolean);
  if (parts.length === 0) return { main: label, sub: '' };
  const last = parts[parts.length - 1].replace(/^(apto\.?|apartamento|ap\.?)\s+/i, '');
  return { main: last, sub: parts.slice(0, -1).join(' · ') };
}

/** Situação de uma unidade na lista: falta algum relógio do recorte ou está tudo lido (lido = no ERP ou esperando envio). */
export function unitDone(group: UnitGroup, state: (m: Meter) => MeterState): boolean {
  return group.meters.every((m) => state(m) === 'done' || state(m) === 'pending');
}

/** Busca pela unidade: "101" acha "101" e "Bloco A - 101"; vazio mostra tudo. */
export function matchUnit(group: UnitGroup, term: string): boolean {
  const t = term.trim().toLocaleLowerCase('pt-BR');
  return t === '' || group.label.toLocaleLowerCase('pt-BR').includes(t);
}

/** "a 40 m daqui", "a 1,2 km daqui" ou "" sem distância. */
export function distanceLabel(meters: number | null): string {
  if (meters === null) return '';
  if (meters < 1000) return `${meters} m daqui`;
  return `${formatReading(Math.round(meters / 100) / 10, 1)} km daqui`;
}

/** "2026-11" → "Novembro de 2026". */
export function competenceLabel(competence: string): string {
  const months = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
  const [y, m] = competence.split('-');
  return `${months[Number(m) - 1] ?? m} de ${y}`;
}

export function currentCompetence(now: Date = new Date()): string {
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
}
