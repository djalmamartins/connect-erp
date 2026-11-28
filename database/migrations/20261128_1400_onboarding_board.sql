-- Checklist de chegada em quadro de equipe (ADR 0694, proposta B escolhida pelo Djalma em 28/11/2026).
-- 1) Anexo em cada item: o arquivo vai para o Disco Virtual (erp_documents, ADR 0047), na nova pasta
--    "Documentos do condomínio", e pode ficar visível no app do morador (shared_with_residents, ADR 0302).
--    Esta tabela só faz o vínculo item <-> documento; exclusão lógica, auditada.
-- 2) Conversa da equipe dentro do item.
-- 3) Dia de trabalho do item ("Fazer em"): vira uma tarefa no Meu Dia do responsável (studio_calendar_events),
--    ligada pelo calendar_event_id.
-- Idempotente (a suíte reaplica as migrations a cada execução).
ALTER TABLE `erp_documents`
  MODIFY COLUMN `folder` enum('atas','contratos','plantas','notas_fiscais','comprovantes','documentos','outros') NOT NULL;

ALTER TABLE `condominium_onboarding_items`
  ADD COLUMN IF NOT EXISTS `work_date` date DEFAULT NULL COMMENT 'Dia de trabalho no Meu Dia do responsável (ADR 0694)' AFTER `expires_at`,
  ADD COLUMN IF NOT EXISTS `calendar_event_id` int unsigned DEFAULT NULL COMMENT 'Tarefa do Meu Dia criada para o item (ADR 0694)' AFTER `work_date`,
  ADD INDEX IF NOT EXISTS `idx_coi_calendar_event` (`calendar_event_id`);

CREATE TABLE IF NOT EXISTS `condominium_onboarding_attachments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `condominium_id` int unsigned NOT NULL,
  `item_id` int unsigned NOT NULL,
  `document_id` int unsigned NOT NULL,
  `created_by` int unsigned DEFAULT NULL,
  `deleted_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_coa_item` (`item_id`, `deleted_at`),
  KEY `idx_coa_condominium` (`condominium_id`, `deleted_at`),
  KEY `idx_coa_document` (`document_id`),
  CONSTRAINT `fk_coa_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_coa_item` FOREIGN KEY (`item_id`) REFERENCES `condominium_onboarding_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_coa_document` FOREIGN KEY (`document_id`) REFERENCES `erp_documents` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_coa_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_coa_deleted_by` FOREIGN KEY (`deleted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `condominium_onboarding_comments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `condominium_id` int unsigned NOT NULL,
  `item_id` int unsigned NOT NULL,
  `user_id` int unsigned DEFAULT NULL,
  `body` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_coc_item` (`item_id`, `deleted_at`, `created_at`),
  KEY `idx_coc_condominium` (`condominium_id`),
  CONSTRAINT `fk_coc_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_coc_item` FOREIGN KEY (`item_id`) REFERENCES `condominium_onboarding_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_coc_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
