-- ADR 0809: férias dos funcionários dos condomínios pela CLT (pedido do Djalma em 09/12/2026). Cada linha é uma parte
-- das férias de um período aquisitivo (identificado pelo dia em que começa), ou o período lançado como tirado antes do
-- sistema (kind = previous, sem datas). O aviso ao funcionário (notice_on) e o pagamento (paid_on) fecham sozinhos os
-- alertas do Meu Dia. Cancelar não apaga: status = cancelled, com quem e o motivo.
CREATE TABLE IF NOT EXISTS `erp_employee_vacations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `condominium_id` int unsigned NOT NULL,
  `employee_id` int unsigned NOT NULL,
  `accrual_start` date NOT NULL COMMENT 'início do período aquisitivo a que as férias pertencem',
  `kind` enum('scheduled','previous') NOT NULL DEFAULT 'scheduled',
  `starts_on` date DEFAULT NULL,
  `ends_on` date DEFAULT NULL,
  `days` smallint unsigned NOT NULL DEFAULT 0 COMMENT 'dias corridos de descanso desta parte',
  `sold_days` tinyint unsigned NOT NULL DEFAULT 0 COMMENT 'abono pecuniário, CLT art. 143 (só na primeira parte)',
  `absences` smallint unsigned NOT NULL DEFAULT 0 COMMENT 'faltas sem justificativa no período aquisitivo, CLT art. 130',
  `notice_on` date DEFAULT NULL COMMENT 'dia em que o funcionário recebeu o aviso por escrito (CLT art. 135)',
  `paid_on` date DEFAULT NULL COMMENT 'dia em que as férias + 1/3 foram pagas (CLT art. 145)',
  `notes` varchar(255) DEFAULT NULL,
  `status` enum('active','cancelled') NOT NULL DEFAULT 'active',
  `cancel_reason` varchar(255) DEFAULT NULL,
  `created_by` int unsigned DEFAULT NULL,
  `updated_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_erp_employee_vacations_employee` (`employee_id`, `status`, `accrual_start`),
  KEY `idx_erp_employee_vacations_condominium` (`condominium_id`, `status`, `starts_on`),
  CONSTRAINT `fk_erp_employee_vacations_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_erp_employee_vacations_employee` FOREIGN KEY (`employee_id`) REFERENCES `erp_employees` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_erp_employee_vacations_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_erp_employee_vacations_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Férias dos funcionários dos condomínios (ADR 0809)';

-- Permissões (prefixo erp. nega sem registro, ADR 0006). Férias são da folha: Financeiro, Auxiliar administrativo e Gerente.
INSERT IGNORE INTO `access_permissions` (`name`,`slug`,`group_name`,`description`) VALUES
('Visualizar férias','erp.vacations.view','ERP Férias','Consultar os períodos e as férias dos funcionários dos condomínios'),
('Gerenciar férias','erp.vacations.manage','ERP Férias','Marcar, avisar, pagar e cancelar as férias dos funcionários dos condomínios');

INSERT IGNORE INTO `access_role_permissions` (`role_id`,`permission_id`)
SELECT r.id, p.id FROM `access_roles` r JOIN `access_permissions` p
WHERE r.slug IN ('developer','super_admin','manager','financial','admin_assistant') AND p.slug IN ('erp.vacations.view','erp.vacations.manage');
