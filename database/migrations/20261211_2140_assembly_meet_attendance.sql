-- ADR 0826: presença da assembleia online pelo relatório do Google Meet. A equipe envia o arquivo que o Meet manda
-- ao organizador (planilha baixada em CSV); cada participante vira uma linha, ligada ao morador e à unidade pelo
-- e-mail ou pelo nome, com a correção à mão. Fica gravado para a lista de presença da ata (Unidade, Nome, Documento,
-- Data, Hora, Tempo de chamada, Votação). Enviar de novo troca as linhas da assembleia (auditado).
-- Idempotente (a suíte reaplica as migrations).
CREATE TABLE IF NOT EXISTS `erp_assembly_online_attendance` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `assembly_id` int unsigned NOT NULL,
  `participant_name` varchar(160) NOT NULL COMMENT 'Nome como apareceu no Meet',
  `email` varchar(254) DEFAULT NULL COMMENT 'E-mail do Meet, quando o relatório traz',
  `resident_id` int unsigned DEFAULT NULL COMMENT 'Morador ligado (proprietário, inquilino...)',
  `unit_id` int unsigned DEFAULT NULL COMMENT 'Unidade ligada; vazio = ainda sem unidade',
  `match_reason` enum('email','name','manual') DEFAULT NULL COMMENT 'Como foi ligado: e-mail, nome ou pela equipe',
  `joined_at` datetime DEFAULT NULL COMMENT 'Primeira entrada na chamada',
  `left_at` datetime DEFAULT NULL COMMENT 'Última saída da chamada',
  `duration_seconds` int unsigned NOT NULL DEFAULT 0 COMMENT 'Tempo de chamada somado de todas as entradas',
  `sessions` smallint unsigned NOT NULL DEFAULT 1 COMMENT 'Quantas vezes entrou',
  `created_by` int unsigned DEFAULT NULL,
  `updated_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_erp_assembly_online_assembly` (`assembly_id`),
  KEY `idx_erp_assembly_online_unit` (`unit_id`),
  KEY `idx_erp_assembly_online_resident` (`resident_id`),
  CONSTRAINT `fk_erp_assembly_online_assembly` FOREIGN KEY (`assembly_id`) REFERENCES `erp_assemblies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_erp_assembly_online_resident` FOREIGN KEY (`resident_id`) REFERENCES `erp_residents` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_erp_assembly_online_unit` FOREIGN KEY (`unit_id`) REFERENCES `erp_units` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_erp_assembly_online_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_erp_assembly_online_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
