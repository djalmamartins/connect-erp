-- Envio dos boletos do mês aos moradores pelo Connect Talk (ADR 0801): e-mail e WhatsApp juntos, em ritmo lento.
-- 1. erp_charge_dispatches: um envio por condomínio e competência, criado pelo botão "Enviar aos moradores".
-- 2. erp_charge_dispatch_items: uma linha por boleto (um por unidade, ADR 0792), com a situação de cada canal.
--    O Talk pega os próximos itens (claim) no ritmo das Configurações; o ERP grava o e-mail na própria fila
--    (charge.ready) e o Talk devolve a situação do WhatsApp.
-- 3. erp_residents.whatsapp_opt_out: quem respondeu SAIR no WhatsApp não recebe mais cobrança por lá.
-- Idempotente (a suíte reaplica as migrations).
CREATE TABLE IF NOT EXISTS `erp_charge_dispatches` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `condominium_id` int unsigned NOT NULL,
  `competence` char(7) NOT NULL COMMENT 'AAAA-MM',
  `status` enum('running','paused','cancelled','finished') NOT NULL DEFAULT 'running',
  `items_count` int unsigned NOT NULL DEFAULT 0,
  `created_by` int unsigned DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_erp_charge_dispatches_condo` (`condominium_id`, `competence`, `status`),
  KEY `idx_erp_charge_dispatches_status` (`status`, `id`),
  CONSTRAINT `fk_erp_charge_dispatches_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_erp_charge_dispatches_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `erp_charge_dispatch_items` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `dispatch_id` int unsigned NOT NULL,
  `condominium_id` int unsigned NOT NULL,
  `unit_id` int unsigned NOT NULL,
  `bank_charge_id` int unsigned NOT NULL,
  `resident_id` int unsigned DEFAULT NULL COMMENT 'Quem recebe pelo WhatsApp (responsável pelo pagamento)',
  `status` enum('queued','claimed','done','cancelled') NOT NULL DEFAULT 'queued',
  `email_status` enum('pending','queued','skipped','cancelled') NOT NULL DEFAULT 'pending',
  `email_outbox_id` int unsigned DEFAULT NULL,
  `whatsapp_status` enum('pending','claimed','sent','delivered','read','failed','skipped','cancelled') NOT NULL DEFAULT 'pending',
  `whatsapp_provider_id` varchar(120) DEFAULT NULL,
  `skip_reason` varchar(160) DEFAULT NULL,
  `last_error` varchar(255) DEFAULT NULL,
  `attempts` tinyint unsigned NOT NULL DEFAULT 0,
  `claimed_at` datetime DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_erp_charge_dispatch_items_charge` (`dispatch_id`, `bank_charge_id`),
  KEY `idx_erp_charge_dispatch_items_queue` (`status`, `dispatch_id`, `id`),
  KEY `idx_erp_charge_dispatch_items_claimed` (`claimed_at`),
  KEY `idx_erp_charge_dispatch_items_unit` (`unit_id`),
  CONSTRAINT `fk_erp_charge_dispatch_items_dispatch` FOREIGN KEY (`dispatch_id`) REFERENCES `erp_charge_dispatches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_erp_charge_dispatch_items_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_erp_charge_dispatch_items_unit` FOREIGN KEY (`unit_id`) REFERENCES `erp_units` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_erp_charge_dispatch_items_charge` FOREIGN KEY (`bank_charge_id`) REFERENCES `erp_bank_charges` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_erp_charge_dispatch_items_resident` FOREIGN KEY (`resident_id`) REFERENCES `erp_residents` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_erp_charge_dispatch_items_outbox` FOREIGN KEY (`email_outbox_id`) REFERENCES `erp_notification_outbox` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `erp_residents`
  ADD COLUMN IF NOT EXISTS `whatsapp_opt_out` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = respondeu SAIR: sem cobrança pelo WhatsApp (ADR 0801)' AFTER `phone_whatsapp`;
