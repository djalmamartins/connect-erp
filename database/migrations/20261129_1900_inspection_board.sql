-- Vistoria em quadro, igual ao checklist de chegada (ADR 0723, pedido do Djalma em 29/11/2026).
-- Cada item da vistoria (inspection_answers) ganha responsável, equipe, prazo para resolver e dia no Meu Dia.
-- O resultado da visita (result) não muda depois de concluir: o relatório mostra o que foi encontrado.
-- O andamento do problema fica em follow_up (Em andamento / Resolvido), que só vale para result = 'issue'.
-- Idempotente (a suíte reaplica as migrations a cada execução).
ALTER TABLE `inspection_answers`
  ADD COLUMN IF NOT EXISTS `follow_up` enum('in_progress','resolved') DEFAULT NULL COMMENT 'Andamento do problema (só com result = issue)',
  ADD COLUMN IF NOT EXISTS `responsible_user_id` int unsigned DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `due_date` date DEFAULT NULL COMMENT 'Resolver até',
  ADD COLUMN IF NOT EXISTS `work_date` date DEFAULT NULL COMMENT 'Fazer em (Meu Dia)',
  ADD COLUMN IF NOT EXISTS `calendar_event_id` int unsigned DEFAULT NULL COMMENT 'Tarefa do responsável no Meu Dia',
  ADD COLUMN IF NOT EXISTS `resolved_at` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `resolved_by` int unsigned DEFAULT NULL;

ALTER TABLE `inspection_answers`
  ADD KEY IF NOT EXISTS `idx_insp_answers_responsible` (`responsible_user_id`),
  ADD CONSTRAINT `fk_insp_answers_responsible` FOREIGN KEY IF NOT EXISTS (`responsible_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_insp_answers_resolved_by` FOREIGN KEY IF NOT EXISTS (`resolved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

-- Chamado "Pendências da vistoria" aberto ao concluir: fecha sozinho quando todos os problemas ficam Resolvido.
ALTER TABLE `inspections`
  ADD COLUMN IF NOT EXISTS `issues_ticket_id` int unsigned DEFAULT NULL COMMENT 'Chamado das pendências encontradas';

-- Equipe do item: cada pessoa com a própria tarefa no Meu Dia (como condominium_onboarding_item_members, ADR 0698).
CREATE TABLE IF NOT EXISTS `inspection_answer_members` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `inspection_id` int unsigned NOT NULL,
  `answer_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL,
  `calendar_event_id` int unsigned DEFAULT NULL,
  `created_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_iam_answer_user` (`answer_id`, `user_id`),
  KEY `idx_iam_user` (`user_id`),
  KEY `idx_iam_inspection` (`inspection_id`),
  CONSTRAINT `fk_iam_inspection` FOREIGN KEY (`inspection_id`) REFERENCES `inspections` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_iam_answer` FOREIGN KEY (`answer_id`) REFERENCES `inspection_answers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_iam_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Conversa da equipe em cada item (como condominium_onboarding_comments).
CREATE TABLE IF NOT EXISTS `inspection_answer_comments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `inspection_id` int unsigned NOT NULL,
  `answer_id` int unsigned NOT NULL,
  `author_id` int unsigned DEFAULT NULL,
  `body` varchar(2000) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_iac_answer` (`answer_id`, `id`),
  KEY `idx_iac_inspection` (`inspection_id`),
  CONSTRAINT `fk_iac_inspection` FOREIGN KEY (`inspection_id`) REFERENCES `inspections` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_iac_answer` FOREIGN KEY (`answer_id`) REFERENCES `inspection_answers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_iac_author` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
