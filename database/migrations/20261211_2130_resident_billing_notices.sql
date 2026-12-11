-- Avisos do boleto no aplicativo do morador e push no celular (ADR 0825, pedido do Djalma em 11/12/2026). Idempotente.
-- Boleto disponível (quando o "Enviar aos moradores" entrega), boleto que vence hoje e atraso com 5, 15, 30, 45 e 60
-- dias viram aviso para quem tem conta no app e vê os boletos da unidade. O texto não leva valor nem linha digitável
-- (aparece na tela bloqueada do celular). O e-mail continua na fila de avisos, com as regras da ADR 0601.
CREATE TABLE IF NOT EXISTS `resident_billing_notices` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) unsigned NOT NULL COMMENT 'Conta do morador no app',
  `condominium_id` int(10) unsigned NOT NULL,
  `unit_id` int(10) unsigned NOT NULL,
  `kind` varchar(12) NOT NULL COMMENT 'ready, due_today, overdue',
  `event_key` varchar(120) NOT NULL COMMENT 'Mesma chave do e-mail: o mesmo aviso não repete',
  `title` varchar(160) NOT NULL,
  `detail` varchar(255) NOT NULL DEFAULT '',
  `path` varchar(120) NOT NULL DEFAULT '/boletos',
  `tone` varchar(10) NOT NULL DEFAULT 'info' COMMENT 'info, warning, danger',
  `push_status` varchar(10) NOT NULL DEFAULT 'none' COMMENT 'none (sem celular), pending, sent, skipped, failed',
  `pushed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_resident_billing_notices_event` (`user_id`, `event_key`),
  KEY `idx_resident_billing_notices_feed` (`user_id`, `condominium_id`, `created_at`),
  KEY `idx_resident_billing_notices_push` (`push_status`, `id`),
  CONSTRAINT `fk_resident_billing_notice_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Avisos do boleto no app do morador (ADR 0825)';
