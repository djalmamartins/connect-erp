-- ADR 0792: "Boleto separado" escolhido ao faturar a leitura. 0 = a conta da leitura vai no boleto da fatura principal
-- da unidade no mês, mesmo faturada antes de a fatura existir; 1 = boleto próprio. Idempotente.
ALTER TABLE `erp_meter_readings`
  ADD COLUMN IF NOT EXISTS `own_boleto` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Boleto separado escolhido ao faturar (ADR 0792)' AFTER `entry_id`;
