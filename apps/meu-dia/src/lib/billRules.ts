import type { Bill } from '../api/team';
import { shortDay } from './day';

/**
 * Regras puras das contas da semana no Meu Dia (ADR 0706), sem React: testadas em __tests__/bills.test.ts.
 */

/** A conta tem o que é preciso para o menu (vem de day_bills ou de um item "bill" do que ficou para trás). */
export type BillLike = Pick<Bill, 'id' | 'description' | 'condominium' | 'amount_cents' | 'due_on' | 'automatic' | 'bank_account_id'> &
  Partial<Pick<Bill, 'paid_on' | 'payment_label' | 'debit_failed' | 'above_average_pct' | 'source' | 'amount_pending' | 'shifted_from'>>;

/** Conta da própria Connect (ADR 0707): a baixa é no ERP, em Minha empresa. */
export function isCompanyBill(b: BillLike): boolean {
  return b.source === 'company';
}

/** Conta fixa de um mês ainda não gerado (ADR 0746): aparece no dia, sem baixa. */
export function isForecastBill(b: BillLike): boolean {
  return b.source === 'forecast';
}

/** Linha de baixo do cartão da conta. */
export function billSubtitle(b: BillLike, today: string): string {
  const parts = [b.condominium, b.payment_label ?? null];
  if (b.paid_on) parts.push(`Pago em ${shortDay(b.paid_on)}`);
  else if (isForecastBill(b)) parts.push('Conta fixa prevista');
  else if (b.amount_pending) parts.push('Falta o valor do mês');
  else if (b.debit_failed) parts.push('Débito não caiu');
  else if (b.due_on < today) parts.push(`Venceu em ${shortDay(b.due_on)}`);
  else if (b.automatic && b.due_on === today) parts.push('Conferir no extrato hoje');
  // Fim de semana e feriado (ADR 0771): a conta aparece no dia útil em que é paga.
  if (b.shifted_from) parts.push(`Vence ${shortDay(b.shifted_from)}`);
  if (b.above_average_pct) parts.push(`${b.above_average_pct}% acima da média`);
  return parts.filter(Boolean).join(' · ');
}

/** Tom do cartão: paga, atrasada (ou débito que não caiu), débito automático ou conta comum. */
export function billTone(b: BillLike, today: string): 'paid' | 'late' | 'auto' | 'open' {
  if (b.paid_on) return 'paid';
  if (b.debit_failed || b.due_on < today) return 'late';
  return b.automatic ? 'auto' : 'open';
}

/** O que o menu oferece (regra pura): débito só a partir do vencimento; Paguei só com conta bancária sugerida. */
export function billOptions(b: BillLike, today: string): ('debit_ok' | 'debit_fail' | 'pay')[] {
  if (b.paid_on || isCompanyBill(b) || isForecastBill(b)) return [];
  if (b.automatic) return b.due_on <= today ? ['debit_ok', 'debit_fail'] : [];
  return b.bank_account_id ? ['pay'] : [];
}
