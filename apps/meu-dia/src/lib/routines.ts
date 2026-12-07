import { ApiError } from '../api/client';
import type { TeamApi } from '../api/team';
import { dialog } from '../ui/Dialog';
import { routineMessage, type RoutineLike } from './routineRules';
import { SAVED_TOAST, wasSaved } from './meuDiaOffline';

export { routineMessage, type RoutineLike } from './routineRules';

/**
 * Rotinas automáticas do Meu Dia por papel (ADR 0758): folha, prestação de contas, boletos e leituras do dia 28, marcos
 * de atraso, reservas, encomendas, seguro, contratos... O sistema monta sozinho e tira quando o trabalho aparece no ERP.
 * Nas que ele não vê sozinho, quem tem a área como dela marca Feito por aqui.
 */
/** Menu da rotina: Feito quando dá; senão só o aviso. Depois de marcar, chama reload. */
export async function routineActions(api: TeamApi, r: RoutineLike, reload: () => Promise<void>): Promise<void> {
  if (!r.can_check || !r.routine || !r.condominium_id || !r.period) {
    await dialog.notice({ title: r.title, message: routineMessage(r) });
    return;
  }
  const choice = await dialog.choose({
    title: r.title,
    message: routineMessage(r),
    options: [{ label: 'Feito', icon: 'checkmark-circle-outline' as const }],
  });
  if (choice !== 0) return;
  try {
    const done = await api.checkRoutine({ routine: r.routine, condominium_id: r.condominium_id, period: r.period });
    dialog.toast(wasSaved(done) ? SAVED_TOAST : 'Feito. Saiu também de quem acompanha.');
    await reload();
  } catch (e) {
    await dialog.notice({ title: 'Não deu certo', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
  }
}
