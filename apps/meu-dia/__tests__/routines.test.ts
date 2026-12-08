import { routineMessage } from '../src/lib/routineRules';
import { shortDay } from '../src/lib/day';

describe('rotinas automáticas do Meu Dia (ADR 0758)', () => {
  const base = { title: 'Pagar o salário dos funcionários', condominium: 'Edifício Serra do Curral', area_label: 'Financeiro', detail: 'Até o 5º dia útil', due_on: '2026-12-07' };
  it('a da pessoa com Feito mostra onde, o detalhe e o prazo', () => {
    expect(routineMessage({ ...base, can_check: true, mode: 'own' })).toBe(`Financeiro · Edifício Serra do Curral\nAté o 5º dia útil\nPrazo ${shortDay('2026-12-07')}`);
  });
  it('a que sai sozinha avisa que fecha pelo ERP', () => {
    expect(routineMessage({ ...base, can_check: false, mode: 'own' })).toContain('Sai sozinho quando o trabalho for feito no ERP.');
  });
  it('quem acompanha vê que sai quando quem cuida fechar', () => {
    const text = routineMessage({ ...base, can_check: false, mode: 'follow' });
    expect(text).toContain('Você acompanha');
    expect(text).not.toContain('Sai sozinho');
  });
});
