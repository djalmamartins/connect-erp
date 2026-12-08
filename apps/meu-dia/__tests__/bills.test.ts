import { billOptions, billSubtitle, billTone, isCompanyBill, isForecastBill, type BillLike } from '../src/lib/billRules';

function bill(over: Partial<BillLike> = {}): BillLike {
  return { id: 1, description: 'Água e esgoto · Copasa', condominium: 'Edifício Serra do Curral', amount_cents: 482000, due_on: '2026-12-01', automatic: false, bank_account_id: 7, ...over };
}

describe('contas da semana (ADR 0706)', () => {
  it('débito automático só pode ser conferido a partir do vencimento', () => {
    expect(billOptions(bill({ automatic: true }), '2026-11-30')).toEqual([]);
    expect(billOptions(bill({ automatic: true }), '2026-12-01')).toEqual(['debit_ok', 'debit_fail']);
  });
  it('Paguei só com conta bancária sugerida; paga não tem ação', () => {
    expect(billOptions(bill(), '2026-11-30')).toEqual(['pay']);
    expect(billOptions(bill({ bank_account_id: null }), '2026-11-30')).toEqual([]);
    expect(billOptions(bill({ paid_on: '2026-11-30' }), '2026-11-30')).toEqual([]);
  });
  it('tom e texto: atrasada, débito que não caiu, valor acima da média', () => {
    expect(billTone(bill(), '2026-12-02')).toBe('late');
    expect(billTone(bill({ automatic: true }), '2026-11-30')).toBe('auto');
    expect(billTone(bill({ paid_on: '2026-12-01' }), '2026-12-02')).toBe('paid');
    expect(billSubtitle(bill({ automatic: true, payment_label: 'Débito automático' }), '2026-12-01')).toBe('Edifício Serra do Curral · Débito automático · Conferir no extrato hoje');
    expect(billSubtitle(bill({ debit_failed: true, above_average_pct: 38 }), '2026-12-02')).toBe('Edifício Serra do Curral · Débito não caiu · 38% acima da média');
  });
  it('conta da Connect (ADR 0707): sem ação no app, baixa em Minha empresa', () => {
    const cemig = bill({ id: -4, source: 'company', condominium: 'Connect (Minha empresa)', bank_account_id: null, amount_pending: true });
    expect(isCompanyBill(cemig)).toBe(true);
    expect(billOptions({ ...cemig, bank_account_id: 7 }, '2026-12-10')).toEqual([]);
    expect(billSubtitle(cemig, '2026-11-30')).toBe('Connect (Minha empresa) · Falta o valor do mês');
    expect(isCompanyBill(bill())).toBe(false);
  });
  it('conta fixa prevista (ADR 0746): aparece no dia, sem ação', () => {
    const salary = bill({ id: -2000001024, source: 'forecast', automatic: true, bank_account_id: null, due_on: '2027-01-08' });
    expect(isForecastBill(salary)).toBe(true);
    expect(billOptions(salary, '2027-01-08')).toEqual([]);
    expect(billSubtitle(salary, '2026-12-02')).toBe('Edifício Serra do Curral · Conta fixa prevista');
    expect(isForecastBill(bill())).toBe(false);
  });
  it('conta do fim de semana (ADR 0771): aparece no dia útil com o vencimento original', () => {
    const sabado = bill({ due_on: '2026-12-14', shifted_from: '2026-12-12' });
    expect(billSubtitle(sabado, '2026-12-14')).toContain('Vence ');
    expect(billTone(sabado, '2026-12-14')).toBe('open');
  });
});
