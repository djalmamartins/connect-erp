-- ADR 0744: papel Auxiliar administrativo (ERP 1.9.3; a versão não passa da 1.9, regra do Djalma em 01/12/2026).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.3','Papel Auxiliar administrativo','Por que subiu: Melhoria: uma pessoa da equipe pode fazer o trabalho do Financeiro e do Operador juntos.

O que mudou:
- Novo papel Auxiliar administrativo em Configurações › Usuários do Sistema, com tudo o que o Financeiro e o Operador abrem.
- As contas da semana no Meu Dia aparecem também para ele.','archived',NULL,'2026-12-01 14:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.3', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-01 14:00:00') manual);
