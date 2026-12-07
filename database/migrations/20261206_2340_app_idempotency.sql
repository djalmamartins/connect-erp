-- ADR 0789: envio repetido dos apps da equipe sem internet. O app manda o cabeçalho Idempotency-Key e o ERP guarda a
-- primeira resposta de sucesso por pessoa, ação e chave, para devolver a mesma resposta sem gravar de novo (chamado
-- do SAC não abre duas vezes). Guardado 14 dias (IdempotentRequests::KEEP_DAYS). Também registra o SAC 1.5.0 e o
-- Meu Dia 1.6.0 em Studio > Versões. Idempotente (a suíte reaplica as migrations).

CREATE TABLE IF NOT EXISTS `erp_app_idempotency` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `scope` varchar(60) NOT NULL COMMENT 'Ação da API, ex.: sac.tickets.store',
  `idem_key` varchar(64) NOT NULL COMMENT 'Cabeçalho Idempotency-Key (UUID gerado no celular)',
  `status` smallint(5) unsigned DEFAULT NULL COMMENT 'NULL = ainda gravando',
  `response` mediumtext DEFAULT NULL COMMENT 'Corpo JSON da primeira resposta de sucesso',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_app_idem` (`user_id`, `scope`, `idem_key`),
  KEY `idx_app_idem_created` (`created_at`),
  CONSTRAINT `fk_app_idem_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Envios repetidos dos apps da equipe (ADR 0789)';

INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('sac','1.5.0','Trabalhar sem internet','Por que subiu: Melhoria pedida pelo Djalma.

O que mudou:
- Sem sinal, o chamado novo e a resposta, com as fotos, ficam guardados no celular e vão sozinhos quando o sinal volta.
- O chamado nunca é aberto duas vezes, mesmo que o sinal caia no meio do envio.
- A Fila e o chamado abrem com a última cópia guardada no celular quando não há internet.
- Uma faixa no topo mostra quantos envios estão guardados no celular.','archived',NULL,'2026-12-06 23:40:00'),
('meudia','1.6.0','Trabalhar sem internet','Por que subiu: Melhoria pedida pelo Djalma.

O que mudou:
- Sem sinal, concluir, cancelar, reabrir e adiar compromisso, marcar rotina feita e criar tarefa ficam guardados no celular e vão sozinhos quando o sinal volta.
- A vistoria já começada segue sem internet: respostas, fotos e a conclusão ficam guardadas e vão na ordem.
- O Painel da visita abre com a última cópia guardada no celular.
- Em Conta, o quadro Guardado no celular mostra o que ainda não chegou ao ERP.
- Dar baixa em conta paga continua só com internet.','archived',NULL,'2026-12-06 23:40:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.5.0', 'current', 'archived') WHERE product = 'sac' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'sac' AND created_by IS NOT NULL AND published_at > '2026-12-06 23:40:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.6.0', 'current', 'archived') WHERE product = 'meudia' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'meudia' AND created_by IS NOT NULL AND published_at > '2026-12-06 23:40:00') manual);
