-- Uso do sistema pelo navegador (ADR 0732, relatório "Uso dos aplicativos", CN-019).
-- Os apps de celular já guardam o aparelho no login (erp_resident_app_tokens.device_name tem "(ios)" ou "(android)",
-- erp_time_clock_devices e erp_gatehouse_devices têm o último acesso). Pelo navegador nada era guardado: esta tabela
-- guarda só quem entrou, por onde (ERP ou app do morador na web) e o tipo de aparelho, com a primeira e a última vez.
-- LGPD: sem IP, sem navegador completo, sem páginas visitadas. Uma linha por pessoa, canal e aparelho; atualizada no
-- máximo a cada 10 minutos por sessão. Apagar a pessoa apaga as linhas (ON DELETE CASCADE). Idempotente.
CREATE TABLE IF NOT EXISTS `erp_web_usage` (
  `user_id` int unsigned NOT NULL,
  `channel` enum('erp','resident') NOT NULL COMMENT 'erp = sistema web da equipe; resident = app do morador no navegador (/app)',
  `platform` enum('android','ios','desktop') NOT NULL COMMENT 'Tipo de aparelho lido do navegador: celular Android, iPhone/iPad ou computador',
  `first_at` datetime NOT NULL,
  `last_at` datetime NOT NULL,
  PRIMARY KEY (`user_id`, `channel`, `platform`),
  KEY `idx_erp_web_usage_last` (`channel`, `last_at`),
  CONSTRAINT `fk_erp_web_usage_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
