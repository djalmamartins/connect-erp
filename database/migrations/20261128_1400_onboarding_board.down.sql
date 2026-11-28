-- Reverte 20261128_1400_onboarding_board (ADR 0694). Os arquivos continuam no Disco Virtual; os da pasta
-- "Documentos do condomínio" passam para "Outros" antes de a pasta sair da lista.
DROP TABLE IF EXISTS `condominium_onboarding_comments`;
DROP TABLE IF EXISTS `condominium_onboarding_attachments`;
ALTER TABLE `condominium_onboarding_items`
  DROP INDEX IF EXISTS `idx_coi_calendar_event`,
  DROP COLUMN IF EXISTS `calendar_event_id`,
  DROP COLUMN IF EXISTS `work_date`;
UPDATE `erp_documents` SET `folder` = 'outros' WHERE `folder` = 'documentos';
ALTER TABLE `erp_documents`
  MODIFY COLUMN `folder` enum('atas','contratos','plantas','notas_fiscais','comprovantes','outros') NOT NULL;
