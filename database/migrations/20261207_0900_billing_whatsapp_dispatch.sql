-- Envio dos boletos do mês pelo WhatsApp oficial, agendado no ERP e feito pelo Connect Talk (ADR 0805, pedido do Djalma
-- em 07/12/2026). O ERP guarda o agendamento e o resultado de cada boleto; o Talk só envia.
-- 1. Opt-in do morador: só recebe boleto pelo WhatsApp quem foi marcado no cadastro (LGPD), como no e-mail (billing_by_email).
ALTER TABLE `erp_residents`
  ADD COLUMN IF NOT EXISTS `billing_by_whatsapp` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = autorizou receber o boleto pelo WhatsApp (ADR 0805)' AFTER `billing_by_email`;

-- 2. Agendamento por condomínio e competência. scheduled → sending (o Talk pegou) → done; canceled só antes de o Talk pegar.
CREATE TABLE IF NOT EXISTS `erp_billing_dispatches` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `condominium_id` int unsigned NOT NULL,
  `competence` char(7) NOT NULL COMMENT 'AAAA-MM',
  `send_at` datetime NOT NULL COMMENT 'Quando o Talk pode começar a enviar',
  `status` enum('scheduled','sending','done','canceled') NOT NULL DEFAULT 'scheduled',
  `created_by` int unsigned DEFAULT NULL,
  `canceled_by` int unsigned DEFAULT NULL,
  `claimed_at` datetime DEFAULT NULL COMMENT 'Quando o Talk pegou a lista',
  `finished_at` datetime DEFAULT NULL,
  `canceled_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_erp_billing_dispatches_due` (`status`, `send_at`),
  KEY `idx_erp_billing_dispatches_condo` (`condominium_id`, `competence`),
  CONSTRAINT `fk_erp_billing_dispatches_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_erp_billing_dispatches_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_erp_billing_dispatches_canceled_by` FOREIGN KEY (`canceled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Um boleto por linha, montado quando o Talk pega a lista (vale o que estiver em aberto naquela hora).
--    resident_id NULL = ninguém da unidade autorizou o WhatsApp (status skipped, reason no_consent).
CREATE TABLE IF NOT EXISTS `erp_billing_dispatch_items` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `dispatch_id` int unsigned NOT NULL,
  `bank_charge_id` int unsigned NOT NULL,
  `unit_id` int unsigned DEFAULT NULL,
  `resident_id` int unsigned DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL COMMENT 'Só dígitos, como estava no cadastro na hora da lista',
  `status` enum('queued','sent','delivered','read','failed','skipped') NOT NULL DEFAULT 'queued',
  `reason` varchar(120) DEFAULT NULL COMMENT 'Motivo de failed/skipped, em texto curto',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_erp_billing_dispatch_items_charge` (`dispatch_id`, `bank_charge_id`),
  KEY `idx_erp_billing_dispatch_items_status` (`dispatch_id`, `status`),
  CONSTRAINT `fk_erp_billing_dispatch_items_dispatch` FOREIGN KEY (`dispatch_id`) REFERENCES `erp_billing_dispatches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_erp_billing_dispatch_items_charge` FOREIGN KEY (`bank_charge_id`) REFERENCES `erp_bank_charges` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_erp_billing_dispatch_items_resident` FOREIGN KEY (`resident_id`) REFERENCES `erp_residents` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
