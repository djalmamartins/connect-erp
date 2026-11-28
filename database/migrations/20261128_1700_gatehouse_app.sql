-- App Portaria (ADR 0696): o tablet ou celular da portaria é ativado no ERP por um código de uso único e fica preso a
-- um condomínio (e, se houver, a uma portaria). Cada porteiro entra no turno com um PIN de 4 números; o porteiro NÃO
-- é usuário do ERP (não ganha conta, não vê financeiro). Só o sha256 dos tokens e o hash do PIN ficam no banco.
-- O livro da portaria guarda as anotações do turno. Entradas, saídas e encomendas registradas pelo app guardam o
-- porteiro (gatehouse_staff_id). Ocorrência aberta pelo app vira chamado OCO com a origem "portaria".
-- Idempotente (a suíte reaplica as migrations).
CREATE TABLE IF NOT EXISTS `erp_gatehouse_staff` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `condominium_id` int unsigned NOT NULL,
  `name` varchar(80) NOT NULL COMMENT 'Nome curto do porteiro, aparece no app e na auditoria',
  `pin_hash` varchar(255) NOT NULL COMMENT 'password_hash do PIN de 4 números',
  `failed_attempts` tinyint unsigned NOT NULL DEFAULT 0,
  `locked_until` datetime DEFAULT NULL COMMENT 'PIN errado 5 vezes trava 15 minutos',
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_by` int unsigned DEFAULT NULL,
  `updated_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_erp_gatehouse_staff_condominium` (`condominium_id`, `status`),
  CONSTRAINT `fk_erp_gatehouse_staff_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_erp_gatehouse_staff_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_erp_gatehouse_staff_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Porteiros do app Portaria (ADR 0696)';

CREATE TABLE IF NOT EXISTS `erp_gatehouse_devices` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `condominium_id` int unsigned NOT NULL,
  `gatehouse_id` int unsigned DEFAULT NULL,
  `label` varchar(80) NOT NULL COMMENT 'Ex.: Tablet do balcão',
  `activation_code_hash` char(64) DEFAULT NULL COMMENT 'sha256 do código de 8 caracteres, apagado na ativação',
  `activation_expires_at` datetime DEFAULT NULL,
  `token_hash` char(64) DEFAULT NULL COMMENT 'sha256 do token do aparelho (gdv_...)',
  `activated_at` datetime DEFAULT NULL,
  `last_seen_at` datetime DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `created_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_erp_gatehouse_devices_token` (`token_hash`),
  UNIQUE KEY `uq_erp_gatehouse_devices_code` (`activation_code_hash`),
  KEY `idx_erp_gatehouse_devices_condominium` (`condominium_id`),
  CONSTRAINT `fk_erp_gatehouse_devices_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_erp_gatehouse_devices_gatehouse` FOREIGN KEY (`gatehouse_id`) REFERENCES `erp_gatehouses` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_erp_gatehouse_devices_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Aparelhos do app Portaria (ADR 0696)';

CREATE TABLE IF NOT EXISTS `erp_gatehouse_shifts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `device_id` int unsigned NOT NULL,
  `staff_id` int unsigned NOT NULL,
  `token_hash` char(64) NOT NULL COMMENT 'sha256 do token do turno (gsh_...)',
  `started_at` datetime NOT NULL,
  `last_seen_at` datetime NOT NULL,
  `expires_at` datetime NOT NULL COMMENT 'Turno vale até 14 horas',
  `ended_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_erp_gatehouse_shifts_token` (`token_hash`),
  KEY `idx_erp_gatehouse_shifts_device` (`device_id`, `ended_at`),
  CONSTRAINT `fk_erp_gatehouse_shifts_device` FOREIGN KEY (`device_id`) REFERENCES `erp_gatehouse_devices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_erp_gatehouse_shifts_staff` FOREIGN KEY (`staff_id`) REFERENCES `erp_gatehouse_staff` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Turnos do app Portaria (ADR 0696)';

CREATE TABLE IF NOT EXISTS `erp_gatehouse_logbook` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `condominium_id` int unsigned NOT NULL,
  `gatehouse_id` int unsigned DEFAULT NULL,
  `staff_id` int unsigned DEFAULT NULL,
  `staff_name` varchar(80) NOT NULL,
  `body` varchar(1000) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_erp_gatehouse_logbook_day` (`condominium_id`, `created_at`),
  CONSTRAINT `fk_erp_gatehouse_logbook_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_erp_gatehouse_logbook_gatehouse` FOREIGN KEY (`gatehouse_id`) REFERENCES `erp_gatehouses` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_erp_gatehouse_logbook_staff` FOREIGN KEY (`staff_id`) REFERENCES `erp_gatehouse_staff` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Livro da portaria (ADR 0696); apagado depois de 1 ano';

ALTER TABLE `erp_access_logs`
  ADD COLUMN IF NOT EXISTS `gatehouse_staff_id` int unsigned DEFAULT NULL COMMENT 'Porteiro que registrou pelo app (ADR 0696)' AFTER `visit_forecast_id`,
  ADD KEY IF NOT EXISTS `idx_erp_access_logs_staff` (`gatehouse_staff_id`);
ALTER TABLE `erp_deliveries`
  ADD COLUMN IF NOT EXISTS `gatehouse_staff_id` int unsigned DEFAULT NULL COMMENT 'Porteiro que recebeu pelo app (ADR 0696)' AFTER `gatehouse_id`,
  ADD KEY IF NOT EXISTS `idx_erp_deliveries_staff` (`gatehouse_staff_id`);

-- Origem "portaria" nos chamados (ocorrência aberta pelo app).
ALTER TABLE studio_support_tickets
    MODIFY COLUMN origin ENUM('helpdesk','erp','site','residents','api','talk','portaria') NOT NULL DEFAULT 'helpdesk';

-- Permissões: ver e gerenciar os aparelhos e porteiros do app (tela CN-014).
INSERT IGNORE INTO `access_permissions` (`name`,`slug`,`group_name`,`description`) VALUES
('Visualizar app da portaria','erp.gatehouse_app.view','ERP Portaria','Ver os aparelhos e os porteiros do app Portaria'),
('Gerenciar app da portaria','erp.gatehouse_app.manage','ERP Portaria','Ativar e desligar aparelhos e cadastrar porteiros com PIN');

INSERT IGNORE INTO `access_role_permissions` (`role_id`,`permission_id`)
SELECT r.id, p.id FROM `access_roles` r JOIN `access_permissions` p
WHERE r.slug IN ('developer','super_admin','manager','operator') AND p.slug IN ('erp.gatehouse_app.view','erp.gatehouse_app.manage');
