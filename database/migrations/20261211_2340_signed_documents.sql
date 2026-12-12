-- ADR 0828: atas, editais e certidões de débitos assinados com certificado digital (pedido do Djalma em 11/12/2026). Só o Administrador global
-- gera. O PDF sai assinado (PAdES) pela Connect e pelo condomínio; quem mais assina recebe um link e devolve o PDF
-- assinado pelo gov.br ou com o próprio certificado. Cada passo é uma versão nova do arquivo: nada é apagado nem regravado.
CREATE TABLE IF NOT EXISTS `erp_signed_documents` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `condominium_id` int unsigned NOT NULL,
  `kind` enum('assembly_minutes','assembly_notice','debt_certificate','tenant_quittance') NOT NULL,
  `source_id` int unsigned NOT NULL COMMENT 'id da assembleia ou do documento da unidade (erp_unit_documents)',
  `title` varchar(190) NOT NULL,
  `status` enum('waiting','complete','cancelled') NOT NULL DEFAULT 'waiting',
  `cancelled_reason` varchar(255) DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `created_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_erp_signed_documents_source` (`kind`, `source_id`),
  KEY `idx_erp_signed_documents_condominium` (`condominium_id`, `status`),
  CONSTRAINT `fk_erp_signed_documents_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_erp_signed_documents_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `erp_signed_document_signers` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `document_id` int unsigned NOT NULL,
  `position` tinyint unsigned NOT NULL,
  `kind` enum('connect','condominium','person') NOT NULL,
  `role_label` varchar(80) NOT NULL COMMENT 'Administradora, Condomínio, Presidente da mesa, Síndico(a)...',
  `name` varchar(160) NOT NULL,
  `status` enum('pending','signed') NOT NULL DEFAULT 'pending',
  `token_hash` char(64) DEFAULT NULL COMMENT 'SHA-256 do link; o link em si nunca é guardado',
  `token_expires_at` datetime DEFAULT NULL,
  `signed_at` datetime DEFAULT NULL,
  `signed_ip` varchar(45) DEFAULT NULL,
  `certificate_name` varchar(160) DEFAULT NULL,
  `certificate_document` varchar(20) DEFAULT NULL,
  `certificate_issuer` varchar(160) DEFAULT NULL,
  `certificate_type` enum('icp_brasil','gov_br','other') DEFAULT NULL,
  `name_matches` tinyint(1) DEFAULT NULL COMMENT 'o nome do certificado bate com o nome digitado',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_erp_signed_document_signers_token` (`token_hash`),
  KEY `idx_erp_signed_document_signers_document` (`document_id`, `position`),
  CONSTRAINT `fk_erp_signed_document_signers_document` FOREIGN KEY (`document_id`) REFERENCES `erp_signed_documents` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `erp_signed_document_versions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `document_id` int unsigned NOT NULL,
  `number` smallint unsigned NOT NULL,
  `path` varchar(255) NOT NULL,
  `sha256` char(64) NOT NULL,
  `size_bytes` int unsigned NOT NULL,
  `label` varchar(190) NOT NULL COMMENT 'quem assinou nesta versão',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_erp_signed_document_versions_number` (`document_id`, `number`),
  CONSTRAINT `fk_erp_signed_document_versions_document` FOREIGN KEY (`document_id`) REFERENCES `erp_signed_documents` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Permissão própria (prefixo erp. nega sem registro, ADR 0006): só Desenvolvedor e Administrador global.
INSERT IGNORE INTO `access_permissions` (`name`,`slug`,`group_name`,`description`) VALUES
('Gerar documentos assinados','erp.signed_documents.manage','ERP Documentos assinados','Gerar e baixar atas e editais assinados com o certificado digital da Connect e do condomínio');

INSERT IGNORE INTO `access_role_permissions` (`role_id`,`permission_id`)
SELECT r.id, p.id FROM `access_roles` r JOIN `access_permissions` p
WHERE r.slug IN ('developer','super_admin') AND p.slug = 'erp.signed_documents.manage';
