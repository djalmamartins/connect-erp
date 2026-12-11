-- ADR 0831: enquetes dos grupos do WhatsApp feitas pelo Connect Talk, guardadas como PROVA ligada à assembleia
-- (e ao item da pauta, se escolhido). Não entram na apuração oficial (erp_assembly_votes): o WhatsApp não confirma
-- a unidade de quem votou. Cada voto (e cada troca de voto) vira uma linha com o hash do que chegou.
-- Idempotente (a suíte reaplica as migrations a cada execução).
CREATE TABLE IF NOT EXISTS `erp_talk_polls` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `condominium_id` int unsigned NOT NULL,
  `assembly_id` int unsigned DEFAULT NULL,
  `item_id` int unsigned DEFAULT NULL,
  `talk_poll_id` int unsigned NOT NULL COMMENT 'Id da enquete no Talk (idempotência)',
  `group_name` varchar(150) DEFAULT NULL,
  `question` varchar(255) NOT NULL,
  `options_json` text NOT NULL,
  `multiple` tinyint(1) NOT NULL DEFAULT 0,
  `created_by_name` varchar(160) DEFAULT NULL COMMENT 'Quem criou no Talk',
  `sent_at` datetime NOT NULL COMMENT 'Quando saiu no grupo',
  `created_by` int unsigned DEFAULT NULL COMMENT 'Usuário de integração do Talk',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_erp_talk_polls_talk` (`talk_poll_id`),
  KEY `idx_erp_talk_polls_assembly` (`assembly_id`, `item_id`),
  KEY `idx_erp_talk_polls_condominium` (`condominium_id`, `sent_at`),
  CONSTRAINT `fk_erp_talk_polls_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_erp_talk_polls_assembly` FOREIGN KEY (`assembly_id`) REFERENCES `erp_assemblies` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_erp_talk_polls_item` FOREIGN KEY (`item_id`) REFERENCES `erp_assembly_items` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_erp_talk_polls_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `erp_talk_poll_votes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `poll_id` int unsigned NOT NULL,
  `talk_vote_id` bigint unsigned NOT NULL COMMENT 'Id do voto no Talk (idempotência)',
  `voter_jid` varchar(80) NOT NULL COMMENT 'Quem votou no WhatsApp (telefone ou código LID)',
  `voter_phone` varchar(20) DEFAULT NULL,
  `voter_name` varchar(160) DEFAULT NULL COMMENT 'Nome no WhatsApp',
  `resident_id` int unsigned DEFAULT NULL COMMENT 'Pessoa achada pelo telefone, no condomínio da enquete',
  `unit_id` int unsigned DEFAULT NULL,
  `unit_label` varchar(80) DEFAULT NULL,
  `options_json` text NOT NULL COMMENT 'Opções escolhidas; lista vazia = tirou o voto',
  `voted_at` datetime NOT NULL,
  `evidence_sha256` char(64) NOT NULL COMMENT 'Hash do voto como chegou do Talk',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_erp_talk_poll_votes_talk` (`poll_id`, `talk_vote_id`),
  KEY `idx_erp_talk_poll_votes_voter` (`poll_id`, `voter_jid`, `voted_at`),
  CONSTRAINT `fk_erp_talk_poll_votes_poll` FOREIGN KEY (`poll_id`) REFERENCES `erp_talk_polls` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
