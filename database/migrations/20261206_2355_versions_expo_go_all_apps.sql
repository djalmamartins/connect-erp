-- ADR 0789: os seis apps ligados de uma vez para o Expo Go, com a página de QR. ERP 1.9.53; a versão não passa da 1.9.
-- (1.9.51 e 1.9.52 ficam para os branches abertos da prévia da cobrança e do app Leituras.) Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.53','Todos os apps no Expo Go de uma vez','Por que subiu: Melhoria pedida pelo Djalma.

O que mudou:
- Novo comando bash tools/apps/expo-go-todos.sh liga os seis apps de celular para o Expo Go de uma vez, cada um na sua porta.
- Uma página no Mac mostra o QR de cada app e, aberta no celular, tem o botão Abrir no Expo Go para trocar de app sem voltar ao Mac.
- Ctrl+C encerra todos juntos.','archived',NULL,'2026-12-06 23:55:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.53', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-06 23:55:00') manual);
