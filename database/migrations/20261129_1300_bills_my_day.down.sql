-- Reverte 20261129_1300 (ADR 0704): contas e condomínios continuam; saem só a forma de pagamento, o valor variável,
-- o dia útil, o "Não caiu" e o responsável financeiro.
ALTER TABLE `condominiums`
  DROP FOREIGN KEY IF EXISTS `fk_condominiums_finance_user`,
  DROP INDEX IF EXISTS `idx_condominiums_finance_user`,
  DROP COLUMN IF EXISTS `finance_user_id`;
ALTER TABLE `erp_entries`
  DROP INDEX IF EXISTS `idx_erp_entries_bills`,
  DROP COLUMN IF EXISTS `debit_failed_note`,
  DROP COLUMN IF EXISTS `debit_failed_by`,
  DROP COLUMN IF EXISTS `debit_failed_at`,
  DROP COLUMN IF EXISTS `payment_method`;
ALTER TABLE `erp_recurring_entries`
  DROP COLUMN IF EXISTS `due_rule`,
  DROP COLUMN IF EXISTS `amount_varies`,
  DROP COLUMN IF EXISTS `payment_method`;
