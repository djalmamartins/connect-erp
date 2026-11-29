-- Equipe no item do checklist de chegada (ADR 0698, pedido do Djalma em 28/11/2026).
-- Além do responsável (condominium_onboarding_items.responsible_user_id, quem responde pelo item), o item pode ter
-- mais pessoas trabalhando junto. Cada pessoa da equipe recebe a própria tarefa no Meu Dia no mesmo dia de trabalho
-- (studio_calendar_events), ligada pelo calendar_event_id desta tabela.
-- Idempotente (a suíte reaplica as migrations a cada execução).
CREATE TABLE IF NOT EXISTS `condominium_onboarding_item_members` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `condominium_id` int unsigned NOT NULL,
  `item_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL,
  `calendar_event_id` int unsigned DEFAULT NULL,
  `created_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_coim_item_user` (`item_id`, `user_id`),
  KEY `idx_coim_user` (`user_id`),
  KEY `idx_coim_condominium` (`condominium_id`),
  CONSTRAINT `fk_coim_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_coim_item` FOREIGN KEY (`item_id`) REFERENCES `condominium_onboarding_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_coim_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
