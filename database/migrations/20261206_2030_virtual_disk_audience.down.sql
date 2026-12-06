-- Reverte 20261206_2030: arquivos da pasta Prestação de contas voltam para Comprovantes, e sai o público escolhido
-- (shared_with_residents fica como está: quem tinha público continua visível a todos).
UPDATE `erp_documents` SET `folder` = 'comprovantes' WHERE `folder` = 'prestacao_contas';
ALTER TABLE `erp_documents`
  MODIFY COLUMN `folder` enum('atas','contratos','plantas','notas_fiscais','comprovantes','documentos','comunicados','outros') NOT NULL,
  DROP COLUMN IF EXISTS `visible_to`;
