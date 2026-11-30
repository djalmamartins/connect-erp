-- Comunicados, edital e ata no modelo dos prints do Djalma (ADR 0735, 30/11/2026).
-- 1) Comunicado: grupos que veem (Proprietário, Inquilino, Morador, Responsável financeiro, Síndico e conselho),
--    "fica no app até" (remoção automática), "imprimir só os anexos" no PDF, lote de vários condomínios e edição.
-- 2) Anexos do comunicado: o arquivo vai para o Disco Virtual do condomínio (erp_documents, ADR 0047), na pasta
--    nova "Comunicados"; esta tabela só faz o vínculo comunicado <-> documento. Exclusão lógica, auditada.
-- 3) Assembleia: edital editado pela equipe antes de convocar (notice_body) e texto livre da ata (minutes_notes),
--    que fica fora do código de conferência da ata gerada.
-- Idempotente (a suíte reaplica as migrations a cada execução).
ALTER TABLE `erp_announcements`
  ADD COLUMN IF NOT EXISTS `audience_groups` varchar(120) DEFAULT NULL COMMENT 'Grupos que veem, separados por vírgula; NULL = todos (ADR 0735)' AFTER `audience`,
  ADD COLUMN IF NOT EXISTS `visible_until` date DEFAULT NULL COMMENT 'Fica no app até este dia; NULL = fica (ADR 0735)' AFTER `send_at`,
  ADD COLUMN IF NOT EXISTS `print_attachments_only` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'PDF só com os anexos (ADR 0735)' AFTER `visible_until`,
  ADD COLUMN IF NOT EXISTS `batch_key` char(32) DEFAULT NULL COMMENT 'Mesmo comunicado enviado a vários condomínios (ADR 0735)' AFTER `print_attachments_only`,
  ADD COLUMN IF NOT EXISTS `edited_by` int unsigned DEFAULT NULL AFTER `created_by`,
  ADD COLUMN IF NOT EXISTS `edited_at` datetime DEFAULT NULL AFTER `edited_by`,
  ADD INDEX IF NOT EXISTS `idx_erp_announcements_batch` (`batch_key`);

ALTER TABLE `erp_documents`
  MODIFY COLUMN `folder` enum('atas','contratos','plantas','notas_fiscais','comprovantes','documentos','comunicados','outros') NOT NULL;

CREATE TABLE IF NOT EXISTS `erp_announcement_attachments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `condominium_id` int unsigned NOT NULL,
  `announcement_id` int unsigned NOT NULL,
  `document_id` int unsigned NOT NULL,
  `position` smallint unsigned NOT NULL DEFAULT 0,
  `created_by` int unsigned DEFAULT NULL,
  `deleted_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_eaa_announcement` (`announcement_id`, `deleted_at`, `position`),
  KEY `idx_eaa_condominium` (`condominium_id`),
  KEY `idx_eaa_document` (`document_id`),
  CONSTRAINT `fk_eaa_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_eaa_announcement` FOREIGN KEY (`announcement_id`) REFERENCES `erp_announcements` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_eaa_document` FOREIGN KEY (`document_id`) REFERENCES `erp_documents` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_eaa_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_eaa_deleted_by` FOREIGN KEY (`deleted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `erp_assemblies`
  ADD COLUMN IF NOT EXISTS `notice_body` mediumtext DEFAULT NULL COMMENT 'Edital editado pela equipe (HTML limpo); NULL = modelo (ADR 0735)' AFTER `announcement_id`,
  ADD COLUMN IF NOT EXISTS `minutes_notes` mediumtext DEFAULT NULL COMMENT 'Texto livre da ata, fora do SHA-256 (ADR 0735)' AFTER `minutes_sha256`,
  ADD COLUMN IF NOT EXISTS `minutes_notes_by` int unsigned DEFAULT NULL AFTER `minutes_notes`,
  ADD COLUMN IF NOT EXISTS `minutes_notes_at` datetime DEFAULT NULL AFTER `minutes_notes_by`;
