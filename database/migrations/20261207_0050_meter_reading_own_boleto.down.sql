-- Reverte 20261207_0050: sem a coluna, a água e o gás faturados com "Boleto separado" voltam a entrar no boleto da fatura.
ALTER TABLE `erp_meter_readings` DROP COLUMN IF EXISTS `own_boleto`;
