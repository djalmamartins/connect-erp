-- Minha empresa: o financeiro da própria Connect (ADR 0703). Não é SaaS (ADR-002) e não tem condominium_id:
-- é o caixa da administradora única, separado do dinheiro dos condomínios. Acesso só para o Administrador
-- global (e o Desenvolvedor). Idempotente (a suíte reaplica as migrations).

-- Contas fixas e impostos: cadastradas uma vez, viram a conta de cada mês (company_entries) no mês em que vencem.
CREATE TABLE IF NOT EXISTS `company_bills` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `category` enum('casa','imposto','equipe','servicos','outros') NOT NULL,
  `amount_cents` bigint unsigned DEFAULT NULL COMMENT 'Valor de todo mês; NULL quando o valor varia',
  `variable_amount` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = a conta do mês nasce sem valor, para confirmar',
  `due_day` tinyint unsigned NOT NULL CHECK (`due_day` BETWEEN 1 AND 31),
  `payment_method` enum('boleto','debito_automatico','pix','transferencia','cartao','dinheiro') NOT NULL DEFAULT 'boleto',
  `starts_on` char(7) NOT NULL COMMENT 'Primeira competência (AAAA-MM)',
  `ends_on` char(7) DEFAULT NULL COMMENT 'Última competência (AAAA-MM), opcional',
  `status` enum('active','paused') NOT NULL DEFAULT 'active',
  `notes` varchar(500) DEFAULT NULL,
  `created_by` int unsigned DEFAULT NULL,
  `updated_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_company_bills_status` (`status`, `category`),
  CONSTRAINT `fk_company_bills_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_company_bills_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Entradas e saídas do caixa da Connect, por competência (o mês do vencimento). As geradas sozinhas têm
-- source_key (bill:ID:AAAA-MM ou fee:ID:AAAA-MM), único: gerar de novo não duplica e uma cancelada não volta.
CREATE TABLE IF NOT EXISTS `company_entries` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `competence` char(7) NOT NULL COMMENT 'AAAA-MM, o mês do vencimento',
  `direction` enum('in','out') NOT NULL,
  `category` enum('honorarios','receita','casa','imposto','equipe','servicos','outros') NOT NULL,
  `description` varchar(160) NOT NULL,
  `amount_cents` bigint unsigned DEFAULT NULL COMMENT 'NULL = valor ainda a confirmar',
  `due_date` date NOT NULL,
  `status` enum('open','paid','cancelled') NOT NULL DEFAULT 'open',
  `paid_on` date DEFAULT NULL,
  `payment_method` enum('boleto','debito_automatico','pix','transferencia','cartao','dinheiro') DEFAULT NULL,
  `bill_id` int unsigned DEFAULT NULL,
  `contract_id` int unsigned DEFAULT NULL COMMENT 'Honorários: contrato de administração (erp_management_contracts)',
  `source_key` varchar(40) DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  `cancel_reason` varchar(255) DEFAULT NULL,
  `created_by` int unsigned DEFAULT NULL,
  `updated_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_company_entries_source` (`source_key`),
  KEY `idx_company_entries_month` (`competence`, `direction`, `status`),
  KEY `idx_company_entries_due` (`status`, `due_date`),
  CONSTRAINT `fk_company_entries_bill` FOREIGN KEY (`bill_id`) REFERENCES `company_bills` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_company_entries_contract` FOREIGN KEY (`contract_id`) REFERENCES `erp_management_contracts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_company_entries_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_company_entries_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Permissões (prefixo erp. nega sem registro, ADR 0006): só Desenvolvedor e Administrador global.
INSERT IGNORE INTO `access_permissions` (`name`,`slug`,`group_name`,`description`) VALUES
('Visualizar Minha empresa','erp.company_finance.view','ERP Minha empresa','Consultar o financeiro da própria Connect: entradas, contas, impostos e o painel do mês'),
('Gerenciar Minha empresa','erp.company_finance.manage','ERP Minha empresa','Lançar, pagar, cancelar e cadastrar as contas fixas e impostos da Connect');

INSERT IGNORE INTO `access_role_permissions` (`role_id`,`permission_id`)
SELECT r.id, p.id FROM `access_roles` r JOIN `access_permissions` p
WHERE r.slug IN ('developer','super_admin') AND p.slug IN ('erp.company_finance.view','erp.company_finance.manage');
