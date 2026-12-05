-- Rotinas automáticas do Meu Dia por papel (ADR 0758, ERP 1.9.18; a versão não passa da 1.9, regra do Djalma em 01/12/2026). Idempotente.
-- my_day_routine_checks: o "Feito" das rotinas que o sistema não vê sozinho (folha, conferir baixas, marcos de atraso; boletos e
--   leituras também fecham sozinhos). Uma linha por rotina, condomínio e período (AAAA-MM do mês ou AAAA-MM-DD do dia).
--   Desfazer apaga a linha. Apagar o condomínio apaga as marcações dele.
CREATE TABLE IF NOT EXISTS `my_day_routine_checks` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `routine` varchar(40) NOT NULL,
  `condominium_id` int unsigned NOT NULL,
  `period` varchar(10) NOT NULL COMMENT 'AAAA-MM (rotina do mês) ou AAAA-MM-DD (do dia)',
  `done_by` int unsigned DEFAULT NULL,
  `done_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_my_day_routine_checks` (`routine`, `condominium_id`, `period`),
  KEY `idx_my_day_routine_checks_condominium` (`condominium_id`),
  CONSTRAINT `fk_mdrc_condominium` FOREIGN KEY (`condominium_id`) REFERENCES `condominiums` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mdrc_user` FOREIGN KEY (`done_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Feito das rotinas automáticas do Meu Dia (ADR 0758)';

INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.18','Meu Dia automático por papel','Por que subiu: Melhoria: pedido do Djalma para o Meu Dia mostrar sozinho o que cada um tem de fazer.

O que mudou:
- O Meu Dia monta sozinho as rotinas de cada condomínio: folha dos funcionários, prestação de contas até o 5º dia útil, leituras e boletos no dia 28, conferir as baixas, unidades que chegaram a 10, 15, 30, 45 ou 60 dias de atraso, reservas para aprovar, encomendas paradas, visitantes vencidos, convites sem resposta, seguro, contratos e mandato vencendo.
- Cada papel vê o que é dele: Financeiro, Operador e Atendente a sua parte; o Auxiliar administrativo a do Financeiro e a do Operacional; o Gerente acompanha o financeiro e vê tudo que ficou para trás; o Administrador global vê tudo.
- O item sai sozinho quando o trabalho aparece no ERP, ou com o botão Feito.
- Gerente e Administrador global veem também o que ficou para trás de cada pessoa da equipe.
- Os dias das leituras, dos boletos e do adiantamento podem mudar por condomínio em Configurações.','archived',NULL,'2026-12-05 01:30:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.18', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-05 01:30:00') manual);
