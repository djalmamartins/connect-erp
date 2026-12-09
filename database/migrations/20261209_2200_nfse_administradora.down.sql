-- Reverte o ADR 0808: tira a tabela da nota da Connect e as colunas novas do pedido.
DROP TABLE IF EXISTS `erp_company_nfse`;
UPDATE `erp_nfse_requests` SET `status` = 'failed' WHERE `status` IN ('blocked','rejected');
ALTER TABLE `erp_nfse_requests`
  DROP COLUMN IF EXISTS `issued_at`,
  DROP COLUMN IF EXISTS `nfse_xml`,
  DROP COLUMN IF EXISTS `message`,
  DROP COLUMN IF EXISTS `attempts`,
  DROP COLUMN IF EXISTS `dps_id`,
  DROP COLUMN IF EXISTS `dps_number`,
  DROP COLUMN IF EXISTS `dps_series`,
  DROP COLUMN IF EXISTS `origin`,
  DROP COLUMN IF EXISTS `environment`,
  MODIFY `status` enum('requested','issued','failed','cancelled') NOT NULL DEFAULT 'requested';
DELETE FROM `erp_settings` WHERE `setting_key` = 'nfse.residents_enabled';
