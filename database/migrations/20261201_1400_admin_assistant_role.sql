-- Papel Auxiliar administrativo (ADR 0744, pedido do Djalma em 01/12/2026): faz o trabalho do Financeiro e o do
-- Operador juntos. É um papel próprio (a tela de usuários dá um papel por pessoa) com a soma das permissões dos
-- dois. Idempotente. Toda migration futura que der ou tirar permissão do Financeiro ou do Operador precisa fazer
-- o mesmo com 'admin_assistant' (o AdminAssistantRoleTest confere isso nos arquivos).

-- 1. O papel, entre o Gerente (50) e o Financeiro (40): o Gerente e o Administrador global podem criá-lo.
INSERT INTO `access_roles` (`name`,`slug`,`level`,`description`) VALUES
('Auxiliar administrativo','admin_assistant',45,'Financeiro e Operador juntos: lançamentos, faturas, boletos, cobrança e fechamento, mais cadastros, rotina, vistorias e chamados dos condomínios ligados')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `level` = VALUES(`level`), `description` = VALUES(`description`);

-- 2. Tudo o que o Financeiro e o Operador têm hoje (SAC e Talk inclusos; o Studio não vem pelo papel, ADR 0691).
INSERT IGNORE INTO `access_role_permissions` (`role_id`,`permission_id`)
SELECT a.id, rp.permission_id FROM `access_roles` a
JOIN `access_roles` r ON r.slug IN ('financial','operator')
JOIN `access_role_permissions` rp ON rp.role_id = r.id
WHERE a.slug = 'admin_assistant';
