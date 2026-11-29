-- Contas da semana no Meu Dia (ADR 0705): as contas fixas de cada condomínio chegam ao Meu Dia do Financeiro.
-- 1. Lançamento fixo: como paga (boleto, débito automático, Pix, guia, transferência), se o valor varia todo mês e se o
--    vencimento é um dia do mês ou o N-ésimo dia útil (salário no 5º dia útil). O lançamento gerado copia a forma.
-- 2. Lançamento: forma de pagamento e o "Não caiu" do débito automático (quando, quem e por quê).
-- 3. Condomínio: responsável financeiro (quem recebe as contas do prédio no Meu Dia; vazio = todos do papel Financeiro).
-- Nenhum dado existente muda: tudo nasce vazio ou com o comportamento de hoje. Idempotente (a suíte reaplica as migrations).
ALTER TABLE `erp_recurring_entries`
  ADD COLUMN IF NOT EXISTS `payment_method` varchar(20) DEFAULT NULL COMMENT 'boleto|debito_automatico|pix|guia|transferencia (ADR 0705)' AFTER `day_of_month`,
  ADD COLUMN IF NOT EXISTS `amount_varies` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = valor previsto, muda todo mês (ADR 0705)' AFTER `payment_method`,
  ADD COLUMN IF NOT EXISTS `due_rule` varchar(16) DEFAULT NULL COMMENT 'NULL/day = dia do mês; business_day = N-ésimo dia útil (ADR 0705)' AFTER `amount_varies`;

ALTER TABLE `erp_entries`
  ADD COLUMN IF NOT EXISTS `payment_method` varchar(20) DEFAULT NULL COMMENT 'Forma de pagamento (ADR 0705)' AFTER `bank_account_id`,
  ADD COLUMN IF NOT EXISTS `debit_failed_at` datetime DEFAULT NULL COMMENT 'Débito automático que não caiu (ADR 0705)' AFTER `payment_method`,
  ADD COLUMN IF NOT EXISTS `debit_failed_by` int unsigned DEFAULT NULL AFTER `debit_failed_at`,
  ADD COLUMN IF NOT EXISTS `debit_failed_note` varchar(500) DEFAULT NULL AFTER `debit_failed_by`,
  ADD KEY IF NOT EXISTS `idx_erp_entries_bills` (`condominium_id`, `nature`, `due_on`);

ALTER TABLE `condominiums`
  ADD COLUMN IF NOT EXISTS `finance_user_id` int unsigned DEFAULT NULL COMMENT 'Responsável financeiro no Meu Dia (ADR 0705)',
  ADD KEY IF NOT EXISTS `idx_condominiums_finance_user` (`finance_user_id`),
  ADD CONSTRAINT `fk_condominiums_finance_user` FOREIGN KEY IF NOT EXISTS (`finance_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;
