-- Conta 2.92 "Cotas renegociadas em acordo" no plano padrão (ADR 0727).
--
-- O acordo com conta de mês fechado quita a conta antiga por compensação nessa despesa, sem reabrir o mês
-- (ADR 0642). A conta não vinha no plano padrão: num banco novo o primeiro acordo desse tipo era recusado
-- pedindo para cadastrá-la. Idempotente e sem mexer no que já existe: só entra se o plano padrão ainda não
-- tiver 2.92 e se a mãe 2 existir, for sintética e de despesa (regra do motor de cadastros).
INSERT INTO `erp_chart_accounts` (`condominium_id`, `code`, `name`, `nature`, `kind`, `notes`)
SELECT NULL, '2.92', 'Cotas renegociadas em acordo', 'despesa', 'analitica', 'Plano padrão Connect (ADR 0727).'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `erp_chart_accounts` x WHERE x.`condominium_id` IS NULL AND x.`code` = '2.92' AND x.`deleted_at` IS NULL)
  AND EXISTS (SELECT 1 FROM `erp_chart_accounts` p WHERE p.`condominium_id` IS NULL AND p.`code` = '2' AND p.`kind` = 'sintetica'
              AND p.`nature` = 'despesa' AND p.`deleted_at` IS NULL);
