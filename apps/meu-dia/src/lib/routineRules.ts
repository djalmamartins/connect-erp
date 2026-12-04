import { shortDay } from './day';

/** Rotinas automáticas do Meu Dia por papel (ADR 0758): regras puras do menu. */
export type RoutineLike = {
  routine?: string;
  title: string;
  detail?: string;
  condominium_id?: number | null;
  condominium?: string | null;
  period?: string;
  due_on: string;
  can_check?: boolean;
  mode?: 'own' | 'follow' | 'late';
  area_label?: string;
};

/** Texto do menu da rotina (regra pura). */
export function routineMessage(r: RoutineLike): string {
  const where = [r.area_label, r.condominium].filter(Boolean).join(' · ');
  const follow = r.mode && r.mode !== 'own' ? '\n\nVocê acompanha: sai daqui quando quem cuida fechar.' : '';
  const how = r.can_check ? '' : r.mode === 'own' || !r.mode ? '\n\nSai sozinho quando o trabalho for feito no ERP.' : '';
  return `${where ? `${where}\n` : ''}${r.detail ? `${r.detail}\n` : ''}Prazo ${shortDay(r.due_on)}${follow}${how}`;
}
