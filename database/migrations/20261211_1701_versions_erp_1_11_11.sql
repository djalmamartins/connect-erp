-- ADR 0824: ERP 1.11.11. A conta fica ativa ao criar a senha pelo link de boas-vindas, e conta inativa não entra.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.11','Conta ativa ao criar a senha','Por que subiu: Pedido do Djalma (11/12): a pessoa da equipe criou a senha, fez o 2FA e entrava no sistema, mas a lista de usuários ainda mostrava "Inativa".

O que mudou:
- Ao criar a senha pelo link de boas-vindas, a conta passa a Ativa sozinha.
- Conta inativa não entra mais (ERP, SAC, Talk, Studio e apps) e quem é inativado sai na hora de todas as sessões.
- O "Esqueci a senha" não reativa uma conta inativa.
- A conta nova da equipe nasce Inativa até a pessoa criar a senha; a lista Usuários do Sistema mostra a marca "Inativa".
- Quem já usava o sistema e aparecia como Inativa foi corrigido para Ativa.
- O aviso da atualização separa quem está sem 2FA de quem ainda não criou a senha.','archived',NULL,'2026-12-11 17:01:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.11.11', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-11 17:01:00') manual);
