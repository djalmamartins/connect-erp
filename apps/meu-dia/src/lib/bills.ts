import { ApiError } from '../api/client';
import type { TeamApi } from '../api/team';
import { dialog } from '../ui/Dialog';
import { billOptions, billSubtitle, isCompanyBill, type BillLike } from './billRules';
import { money } from './format';
import { shortDay } from './day';

export { billOptions, billSubtitle, billTone, isCompanyBill, type BillLike } from './billRules';

/**
 * Contas da semana no Meu Dia (ADR 0706): as contas a pagar do condomínio aparecem no dia do vencimento para quem cuida
 * do financeiro. Paguei dá a baixa; no débito automático, Caiu ou Não caiu. Regras puras em billRules.ts.
 */

/** Menu da conta. Depois de mudar, chama reload. */
export async function billActions(api: TeamApi, b: BillLike, today: string, reload: () => Promise<void>): Promise<void> {
  const options = billOptions(b, today);
  const message = [`${money(b.amount_cents)} · vence ${shortDay(b.due_on)}`, billSubtitle(b, today)].join('\n');
  if (options.length === 0) {
    const why = b.paid_on
      ? 'Esta conta já foi paga.'
      : isCompanyBill(b)
        ? 'Conta da Connect: dê a baixa pelo ERP, em Minha empresa › Lançamentos.'
        : b.automatic
        ? 'Débito automático: confira no extrato no dia do vencimento.'
        : 'Sem conta bancária sugerida: dê a baixa pelo ERP, em Contas a pagar.';
    await dialog.notice({ title: b.description, message: `${message}\n\n${why}` });
    return;
  }
  const labels = { debit_ok: 'Caiu, conferido', debit_fail: 'Não caiu', pay: 'Paguei hoje' } as const;
  const choice = await dialog.choose({
    title: b.description,
    message,
    options: options.map((o) => ({ label: labels[o], danger: o === 'debit_fail', icon: o === 'debit_fail' ? ('alert-circle-outline' as const) : ('checkmark-circle-outline' as const) })),
  });
  if (choice === null || choice === undefined) return;
  const picked = options[choice];
  if (!picked) return;
  try {
    if (picked === 'pay') {
      await api.payBill(b.id);
      dialog.toast('Paga. A baixa já está no ERP.');
    } else if (picked === 'debit_ok') {
      await api.checkDebit(b.id, true);
      dialog.toast('Conferido');
    } else {
      const ok = await dialog.confirm({
        title: 'O débito não caiu?',
        message: 'Os gerentes são avisados e a conta continua em vermelho até ser paga.',
        confirm: 'Não caiu',
        tone: 'error',
      });
      if (!ok) return;
      await api.checkDebit(b.id, false);
      dialog.toast('Registrado');
    }
    await reload();
  } catch (e) {
    await dialog.notice({ title: 'Não deu certo', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
  }
}
