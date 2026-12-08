-- ADR 0802: migration que mudou só no comentário não para mais o lab; porta à mão no expo-go-todos.sh. ERP 1.9.65; a versão não passa da 1.9.
-- (1.9.62 a 1.9.64 já estão na main.) Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.65','Lab atualiza mesmo com comentário mudado','Por que subiu: Correção de erro achado pelo Djalma.

O que mudou:
- O bash tools/lab-atualizar.sh parava com "Migration alterada depois de aplicada: 20261201_1900_talk_staff_sessions.sql", porque só o comentário dela tinha mudado.
- Agora o lab aceita essa mudança de comentário e segue; mudança no SQL continua parando.
- No bash tools/apps/expo-go-todos.sh dá para escolher a porta de um app, por exemplo morador=9081.','archived',NULL,'2026-12-07 21:30:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.65', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-07 21:30:00') manual);
