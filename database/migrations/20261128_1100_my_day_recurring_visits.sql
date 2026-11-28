-- Tarefas que se repetem e visitas da quinzena no Meu Dia (ADR 0689). Idempotente.
-- my_day_recurrences: a regra ("todo dia 28", "de segunda a sexta"...). Cada ocorrência vira um compromisso comum em
--   studio_calendar_events, criado com até 62 dias de antecedência (ao salvar, ao abrir o Meu Dia e pela rotina diária).
--   recurrence_id + occurs_on é único: a rotina pode rodar várias vezes sem duplicar, e uma ocorrência adiada não volta.
-- studio_calendar_events.type ganha 'visit' (Visita): as visitas marcadas pelo ciclo da quinzena e as marcadas à mão.
CREATE TABLE IF NOT EXISTS `my_day_recurrences` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(180) NOT NULL,
  `description` text DEFAULT NULL,
  `type` enum('meeting','task','deadline','support','visit') NOT NULL DEFAULT 'task',
  `start_time` time NOT NULL,
  `end_time` time DEFAULT NULL,
  `frequency` enum('daily','weekdays','weekly','biweekly','monthly') NOT NULL,
  `month_day` tinyint unsigned DEFAULT NULL COMMENT 'Todo mês: dia 1 a 31 (mês mais curto: último dia)',
  `starts_on` date NOT NULL COMMENT 'Primeira ocorrência; semanal e a cada 2 semanas contam a partir dela',
  `ends_on` date DEFAULT NULL COMMENT 'Última data possível (vazio: sem fim)',
  `status` enum('active','ended') NOT NULL DEFAULT 'active',
  `generated_until` date DEFAULT NULL COMMENT 'Até que dia as ocorrências já foram criadas',
  `assigned_to` int unsigned NOT NULL,
  `condominium_id` int unsigned DEFAULT NULL,
  `created_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_my_day_recurrences_user` (`assigned_to`, `status`),
  KEY `idx_my_day_recurrences_generated` (`status`, `generated_until`),
  CONSTRAINT `fk_mdrec_assigned` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mdrec_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_mdrec_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Tarefas que se repetem no Meu Dia (ADR 0689)';

ALTER TABLE `studio_calendar_events`
    MODIFY COLUMN `type` enum('meeting','task','deadline','support','visit') NOT NULL DEFAULT 'meeting',
    ADD COLUMN IF NOT EXISTS `recurrence_id` int unsigned DEFAULT NULL COMMENT 'Tarefa que se repete (ADR 0689)' AFTER `ticket_id`,
    ADD COLUMN IF NOT EXISTS `occurs_on` date DEFAULT NULL COMMENT 'Dia previsto da ocorrência, mesmo se for adiada (ADR 0689)' AFTER `recurrence_id`,
    ADD UNIQUE KEY IF NOT EXISTS `uq_calendar_recurrence_day` (`recurrence_id`, `occurs_on`),
    ADD INDEX IF NOT EXISTS `idx_calendar_type_condominium` (`type`, `condominium_id`, `starts_at`);
