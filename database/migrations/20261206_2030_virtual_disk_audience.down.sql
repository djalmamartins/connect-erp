-- Reverte 20261206_2030: arquivos da pasta Prestação de contas voltam para Comprovantes, e sai o público escolhido
-- (shared_with_residents fica como está: quem tinha público continua visível a todos).
UPDATE `erp_documents` SET `folder` = 'comprovantes' WHERE `folder` = 'prestacao_contas';
ALTER TABLE `erp_documents`
  MODIFY COLUMN `folder` enum('atas','contratos','plantas','notas_fiscais','comprovantes','documentos','comunicados','outros') NOT NULL,
  DROP COLUMN IF EXISTS `visible_to`;

-- Tira a 1.9.47 de Studio > Versões; a mais recente que sobrar volta a ser a atual.
DELETE FROM movesos_versions WHERE created_by IS NULL AND product = 'erp' AND version = '1.9.47';
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'erp' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'erp';
