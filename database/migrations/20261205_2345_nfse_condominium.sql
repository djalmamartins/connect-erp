-- NFS-e do condomínio para o pagador da taxa (ADR 0764). Etapa 3 do plano de 14/11/2026 (ADR 0402).
-- Esclarecimento da Receita e do CGIBS de 27/11/2026: o condomínio só emite quando optou pelo regime regular
-- (todas as cobranças) ou quando as taxas ficam abaixo de 80% da receita (só as outras operações). Por isso cada
-- condomínio tem uma situação fiscal, que nasce "não obrigado", e um alerta dos 80%.
-- Idempotente (a suíte reaplica as migrations).

-- Certificado digital A1 (e-CNPJ) do condomínio: .pfx e senha cifrados no cofre (BankVault), só metadados abertos.
CREATE TABLE IF NOT EXISTS `erp_nfse_certificates` (
  `condominium_id` int unsigned NOT NULL,
  `secrets` blob NOT NULL COMMENT 'pfx (base64) e senha, JSON cifrado no cofre; nunca em texto aberto',
  `holder_name` varchar(160) NOT NULL COMMENT 'Titular (CN do certificado)',
  `holder_document` varchar(14) DEFAULT NULL COMMENT 'CNPJ do titular lido do certificado',
  `issuer_name` varchar(160) DEFAULT NULL COMMENT 'Autoridade certificadora',
  `serial_hint` varchar(12) DEFAULT NULL COMMENT 'Só o fim do número de série, para conferência',
  `valid_from` date NOT NULL,
  `expires_on` date NOT NULL,
  `fingerprint` char(64) NOT NULL COMMENT 'sha256 do certificado público',
  `created_by` int unsigned DEFAULT NULL,
  `updated_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`condominium_id`),
  KEY `idx_erp_nfse_certificates_expires` (`expires_on`),
  CONSTRAINT `fk_erp_nfse_certificates_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_erp_nfse_certificates_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_erp_nfse_certificates_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Situação fiscal e dados da DPS de cada condomínio. Sem linha = não obrigado.
CREATE TABLE IF NOT EXISTS `erp_nfse_profiles` (
  `condominium_id` int unsigned NOT NULL,
  `situation` enum('not_required','below_80','regular_opt_in') NOT NULL DEFAULT 'not_required',
  `starts_on` date NOT NULL DEFAULT '2027-01-01' COMMENT 'Pagamentos a partir desta data entram nas notas',
  `issue_moment` enum('payment','manual') NOT NULL DEFAULT 'payment' COMMENT 'payment = sai sozinha na baixa',
  `city_code` char(7) DEFAULT NULL COMMENT 'Código IBGE do município do condomínio (cLocEmi, cMun)',
  `operation_code` char(6) DEFAULT NULL COMMENT 'cIndOp: indicador da operação, dado pelo contador',
  `cst` char(3) DEFAULT NULL COMMENT 'CST do IBS/CBS, dado pelo contador',
  `class_code` char(6) DEFAULT NULL COMMENT 'cClassTrib, dado pelo contador',
  `nbs_code` varchar(9) DEFAULT NULL COMMENT 'Código NBS, se o contador pedir',
  `dps_series` char(5) NOT NULL DEFAULT '00001',
  `next_dps_number` bigint unsigned NOT NULL DEFAULT 1,
  `updated_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`condominium_id`),
  CONSTRAINT `fk_erp_nfse_profiles_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_erp_nfse_profiles_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Uma nota por boleto pago (ou por conta a receber paga sem boleto). source_key evita nota em dobro.
CREATE TABLE IF NOT EXISTS `erp_nfse_documents` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `condominium_id` int unsigned NOT NULL,
  `unit_id` int unsigned DEFAULT NULL,
  `entry_id` int unsigned NOT NULL COMMENT 'Conta a receber principal',
  `charge_id` int unsigned DEFAULT NULL COMMENT 'Boleto pago, quando houver',
  `source_key` varchar(40) NOT NULL COMMENT 'charge:ID ou entry:ID',
  `taker_resident_id` int unsigned DEFAULT NULL COMMENT 'Tomador: quem paga (proprietário, inquilino ou responsável)',
  `environment` enum('restricted','production') NOT NULL,
  `amount_cents` bigint unsigned NOT NULL,
  `paid_on` date NOT NULL,
  `status` enum('waiting','pending','blocked','issued','rejected','failed','cancelled') NOT NULL DEFAULT 'pending' COMMENT 'waiting = espera alguém clicar em Emitir',
  `dps_series` char(5) DEFAULT NULL,
  `dps_number` bigint unsigned DEFAULT NULL,
  `dps_id` varchar(45) DEFAULT NULL,
  `access_key` varchar(60) DEFAULT NULL COMMENT 'Chave de acesso da NFS-e',
  `nfse_number` varchar(20) DEFAULT NULL,
  `nfse_xml` mediumblob DEFAULT NULL COMMENT 'XML da NFS-e autorizada, gzip (guardar por 5 anos)',
  `message` varchar(500) DEFAULT NULL COMMENT 'O que falta ou o que a Receita respondeu',
  `attempts` tinyint unsigned NOT NULL DEFAULT 0,
  `emailed_at` timestamp NULL DEFAULT NULL,
  `issued_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_erp_nfse_documents_source` (`environment`, `source_key`),
  UNIQUE KEY `uq_erp_nfse_documents_dps` (`dps_id`),
  KEY `idx_erp_nfse_documents_condominium` (`condominium_id`, `status`, `paid_on`),
  CONSTRAINT `fk_erp_nfse_documents_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_erp_nfse_documents_entry` FOREIGN KEY (`entry_id`) REFERENCES `erp_entries` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inscrição imobiliária da unidade (IPTU), que vai na nota junto com o CIB (grupo imovel da NT 009).
ALTER TABLE `erp_units`
  ADD COLUMN IF NOT EXISTS `iptu_registration` varchar(30) DEFAULT NULL COMMENT 'Inscrição imobiliária municipal (IPTU), ADR 0764' AFTER `cib`;

-- Permissões (prefixo erp. nega sem registro, ADR 0006). Ver: Admin global, Desenvolvedor, Gerente, Financeiro e Auxiliar administrativo;
-- mudar situação fiscal, certificado e emitir: Admin global, Desenvolvedor e Gerente.
INSERT IGNORE INTO `access_permissions` (`name`,`slug`,`group_name`,`description`) VALUES
('Visualizar notas fiscais do condomínio','erp.nfse.view','ERP Nota fiscal','Ver a situação fiscal, o certificado (sem segredo) e as notas emitidas'),
('Gerenciar notas fiscais do condomínio','erp.nfse.manage','ERP Nota fiscal','Enviar e trocar o certificado A1, mudar a situação fiscal e emitir notas');

INSERT IGNORE INTO `access_role_permissions` (`role_id`,`permission_id`)
SELECT r.id, p.id FROM `access_roles` r JOIN `access_permissions` p
WHERE r.slug IN ('developer','super_admin','manager','financial','admin_assistant') AND p.slug = 'erp.nfse.view';
INSERT IGNORE INTO `access_role_permissions` (`role_id`,`permission_id`)
SELECT r.id, p.id FROM `access_roles` r JOIN `access_permissions` p
WHERE r.slug IN ('developer','super_admin','manager') AND p.slug = 'erp.nfse.manage';

-- Studio > Versões (ERP 1.9.25; a versão não passa da 1.9).
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.25','Nota fiscal do condomínio','Por que subiu: Melhoria: o Djalma pediu para terminar a NFS-e do condomínio e deixar pronta para teste.

O que mudou:
- Condomínios > Nota fiscal: certificado digital A1 de cada condomínio (enviar, trocar, validade e titular).
- Situação fiscal do condomínio (não obrigado, taxas abaixo de 80% ou regime regular) com a conta dos 80%.
- Alerta no sininho quando as taxas chegam perto de 80% da receita ou ficam abaixo.
- Nota emitida sozinha na baixa do boleto, pela API Nacional, em produção restrita (teste) até a sua liberação.
- E-mail da nota para quem pagou, com o número e a chave de acesso.
- Inscrição do IPTU na unidade, junto com o CIB.','archived',NULL,'2026-12-05 23:45:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.25', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-05 23:45:00') manual);
