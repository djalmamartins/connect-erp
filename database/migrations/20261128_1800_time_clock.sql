-- Ponto dos funcionários pelo app Connect Ponto (ADR 0697), como controle interno (decisão do Djalma, 28/11/2026):
-- registro do programa no INPI e assinatura ICP-Brasil (REP-P da Portaria MTP 671/2021) ficam para uma segunda etapa.
-- Batem ponto os funcionários dos condomínios (erp_employees, empregador = o condomínio) e a equipe da Connect
-- (users com acesso ao ERP, empregador = a Connect). Cada pessoa usa um celular ativado no ERP; a marcação só entra
-- dentro do raio do prédio (condominium_geolocations, o mesmo ponto da vistoria) ou do escritório da Connect.
-- Marcações nunca são alteradas nem apagadas: ajuste é um pedido aprovado que inclui uma marcação nova ou
-- desconsidera uma existente, e as duas ficam guardadas. Idempotente (a suíte reaplica as migrations).

CREATE TABLE IF NOT EXISTS `erp_time_clock_offices` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `latitude` decimal(10,7) NOT NULL,
  `longitude` decimal(10,7) NOT NULL,
  `radius_m` smallint(5) unsigned NOT NULL DEFAULT 80,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `updated_by` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_tco_user` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Escritórios da Connect onde a equipe bate ponto (ADR 0697)';

CREATE TABLE IF NOT EXISTS `erp_time_clock_devices` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `worker_type` enum('employee','team') NOT NULL,
  `employee_id` int(10) unsigned DEFAULT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `condominium_id` int(10) unsigned DEFAULT NULL COMMENT 'Empregador do funcionário do condomínio; NULL para a equipe da Connect',
  `activation_hash` char(64) DEFAULT NULL COMMENT 'sha256 do código de ativação de 6 números, uso único',
  `activation_expires_at` datetime DEFAULT NULL,
  `token_hash` char(64) DEFAULT NULL COMMENT 'sha256 do token do aparelho; o token só fica no celular',
  `device_name` varchar(80) DEFAULT NULL,
  `activated_at` datetime DEFAULT NULL,
  `last_seen_at` datetime DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `revoked_reason` varchar(40) DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tcd_token` (`token_hash`),
  KEY `idx_tcd_employee` (`employee_id`,`revoked_at`),
  KEY `idx_tcd_user` (`user_id`,`revoked_at`),
  KEY `idx_tcd_condominium` (`condominium_id`),
  CONSTRAINT `fk_tcd_employee` FOREIGN KEY (`employee_id`) REFERENCES `erp_employees` (`id`),
  CONSTRAINT `fk_tcd_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_tcd_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`),
  CONSTRAINT `fk_tcd_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Celular ativado de cada pessoa que bate ponto (ADR 0697)';

CREATE TABLE IF NOT EXISTS `erp_time_clock_punches` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `employer_key` varchar(20) NOT NULL COMMENT 'condo:{id} ou connect; cada empregador tem a própria sequência',
  `nsr` int(10) unsigned NOT NULL COMMENT 'Número sequencial do registro, por empregador',
  `worker_type` enum('employee','team') NOT NULL,
  `employee_id` int(10) unsigned DEFAULT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `worker_document` char(11) DEFAULT NULL COMMENT 'CPF de quem bateu, somente dígitos',
  `condominium_id` int(10) unsigned DEFAULT NULL COMMENT 'Prédio onde bateu (NULL no escritório)',
  `office_id` int(10) unsigned DEFAULT NULL,
  `punched_at` datetime NOT NULL COMMENT 'Hora da marcação (horário de Brasília)',
  `received_at` datetime NOT NULL COMMENT 'Hora em que o servidor gravou',
  `method` enum('gps','qr','adjustment') NOT NULL DEFAULT 'gps',
  `offline` tinyint(1) NOT NULL DEFAULT 0,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `accuracy_m` decimal(8,1) DEFAULT NULL,
  `distance_m` decimal(8,1) DEFAULT NULL,
  `device_id` int(10) unsigned DEFAULT NULL,
  `client_id` char(36) DEFAULT NULL COMMENT 'Id gerado no celular: reenviar a mesma marcação não duplica',
  `adjustment_id` int(10) unsigned DEFAULT NULL,
  `prev_hash` char(64) DEFAULT NULL,
  `hash` char(64) NOT NULL COMMENT 'sha256 do registro encadeado ao anterior do mesmo empregador',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tcp_nsr` (`employer_key`,`nsr`),
  UNIQUE KEY `uq_tcp_client` (`device_id`,`client_id`),
  KEY `idx_tcp_employee` (`employee_id`,`punched_at`),
  KEY `idx_tcp_user` (`user_id`,`punched_at`),
  KEY `idx_tcp_condominium` (`condominium_id`,`punched_at`),
  CONSTRAINT `fk_tcp_employee` FOREIGN KEY (`employee_id`) REFERENCES `erp_employees` (`id`),
  CONSTRAINT `fk_tcp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_tcp_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`),
  CONSTRAINT `fk_tcp_office` FOREIGN KEY (`office_id`) REFERENCES `erp_time_clock_offices` (`id`),
  CONSTRAINT `fk_tcp_device` FOREIGN KEY (`device_id`) REFERENCES `erp_time_clock_devices` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Marcações de ponto, só inclusão (ADR 0697)';

CREATE TABLE IF NOT EXISTS `erp_time_clock_attempts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `device_id` int(10) unsigned NOT NULL,
  `reason` enum('outside','mocked','accuracy','no_place','qr_invalid') NOT NULL,
  `condominium_id` int(10) unsigned DEFAULT NULL,
  `distance_m` decimal(10,1) DEFAULT NULL,
  `accuracy_m` decimal(8,1) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_tca_device` (`device_id`,`created_at`),
  KEY `idx_tca_created` (`created_at`),
  CONSTRAINT `fk_tca_device` FOREIGN KEY (`device_id`) REFERENCES `erp_time_clock_devices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Tentativas recusadas (fora do local, local falso), 90 dias (ADR 0697)';

CREATE TABLE IF NOT EXISTS `erp_time_clock_adjustments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `kind` enum('include','disregard') NOT NULL,
  `worker_type` enum('employee','team') NOT NULL,
  `employee_id` int(10) unsigned DEFAULT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `condominium_id` int(10) unsigned DEFAULT NULL COMMENT 'Empregador do funcionário; NULL para a equipe',
  `punch_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Marcação desconsiderada (kind = disregard)',
  `requested_at` datetime DEFAULT NULL COMMENT 'Hora da marcação que faltou (kind = include)',
  `reason` varchar(255) NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `decided_by` int(10) unsigned DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `decision_note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_tcadj_status` (`status`,`condominium_id`),
  KEY `idx_tcadj_employee` (`employee_id`),
  KEY `idx_tcadj_user` (`user_id`),
  CONSTRAINT `fk_tcadj_employee` FOREIGN KEY (`employee_id`) REFERENCES `erp_employees` (`id`),
  CONSTRAINT `fk_tcadj_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_tcadj_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`),
  CONSTRAINT `fk_tcadj_punch` FOREIGN KEY (`punch_id`) REFERENCES `erp_time_clock_punches` (`id`),
  CONSTRAINT `fk_tcadj_decided_by` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Pedidos de ajuste do ponto; o original nunca muda (ADR 0697)';

CREATE TABLE IF NOT EXISTS `erp_time_clock_qr_codes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `condominium_id` int(10) unsigned DEFAULT NULL,
  `office_id` int(10) unsigned DEFAULT NULL,
  `token` char(32) NOT NULL COMMENT 'Conteúdo do QR impresso na portaria; vale só perto do local (reserva do GPS fraco)',
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `revoked_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tcqr_token` (`token`),
  KEY `idx_tcqr_condominium` (`condominium_id`,`revoked_at`),
  CONSTRAINT `fk_tcqr_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`),
  CONSTRAINT `fk_tcqr_office` FOREIGN KEY (`office_id`) REFERENCES `erp_time_clock_offices` (`id`),
  CONSTRAINT `fk_tcqr_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='QR code da portaria para bater ponto com GPS fraco (ADR 0697)';

-- Permissões (prefixo erp. nega sem registro, ADR 0006).
INSERT IGNORE INTO `access_permissions` (`name`,`slug`,`group_name`,`description`) VALUES
('Visualizar ponto','erp.time_clock.view','ERP Ponto','Consultar o espelho do ponto dos funcionários e da equipe'),
('Gerenciar ponto','erp.time_clock.manage','ERP Ponto','Ativar e desligar celulares, aprovar ajustes e cadastrar o escritório');

INSERT IGNORE INTO `access_role_permissions` (`role_id`,`permission_id`)
SELECT r.id, p.id FROM `access_roles` r JOIN `access_permissions` p
WHERE r.slug IN ('developer','super_admin','manager') AND p.slug IN ('erp.time_clock.view','erp.time_clock.manage');
