-- ADR 0789 (ajuste): porta ocupada vira a próxima livre no expo-go-todos.sh. ERP 1.9.61; a versão não passa da 1.9.
-- (1.9.54 a 1.9.60 já estão na main.) Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.61','Expo Go: porta ocupada não para mais','Por que subiu: Correção de erro achado pelo Djalma.

O que mudou:
- O bash tools/apps/expo-go-todos.sh parava com "a porta 8081 do morador já está em uso".
- Agora, com a porta de um app ocupada, ele usa a próxima livre, avisa qual usou e segue; a página e o QR já saem com a porta nova.','archived',NULL,'2026-12-07 06:40:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.61', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-07 06:40:00') manual);
