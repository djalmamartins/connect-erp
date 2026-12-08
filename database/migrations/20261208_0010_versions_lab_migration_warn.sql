-- ADR 0802 (ajuste): no lab, migration alterada depois de aplicada só avisa. ERP 1.9.67; a versão não passa da 1.9.
-- (1.9.66 fica para o branch aberto do PR #941.) Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.67','Lab não para por migration alterada','Por que subiu: Correção de erro achado pelo Djalma.

O que mudou:
- O bash tools/lab-atualizar.sh parava com "Migration alterada depois de aplicada" quando a migration tinha sido aplicada por um branch antes do merge.
- No lab agora só aparece um aviso e a atualização segue; em produção continua parando.','archived',NULL,'2026-12-08 00:10:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.67', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-08 00:10:00') manual);
