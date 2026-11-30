-- Reverte 20261130_1300_announcements_letterhead (ADR 0735). Os arquivos continuam no Disco Virtual; os da pasta
-- "Comunicados" passam para "Outros" antes de a pasta sair da lista.
DROP TABLE IF EXISTS `erp_announcement_attachments`;
UPDATE `erp_documents` SET `folder` = 'outros' WHERE `folder` = 'comunicados';
ALTER TABLE `erp_documents`
  MODIFY COLUMN `folder` enum('atas','contratos','plantas','notas_fiscais','comprovantes','documentos','outros') NOT NULL;
ALTER TABLE `erp_announcements`
  DROP INDEX IF EXISTS `idx_erp_announcements_batch`,
  DROP COLUMN IF EXISTS `audience_groups`,
  DROP COLUMN IF EXISTS `visible_until`,
  DROP COLUMN IF EXISTS `print_attachments_only`,
  DROP COLUMN IF EXISTS `batch_key`,
  DROP COLUMN IF EXISTS `edited_by`,
  DROP COLUMN IF EXISTS `edited_at`;
ALTER TABLE `erp_assemblies`
  DROP COLUMN IF EXISTS `notice_body`,
  DROP COLUMN IF EXISTS `minutes_notes`,
  DROP COLUMN IF EXISTS `minutes_notes_by`,
  DROP COLUMN IF EXISTS `minutes_notes_at`;
