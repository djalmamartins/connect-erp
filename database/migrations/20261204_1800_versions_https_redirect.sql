-- ADR 0752: http:// vai para https:// também no .htaccess, só em produção (ERP 1.9.10; a versão não passa da 1.9).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.10','Endereço sem https abre direto','Por que subiu: Correção: digitar o endereço sem https:// não abria o sistema.

O que mudou:
- Em produção, quem digita http:// ou só o endereço (connectcondominios.com.br, erp., studio., app.) vai direto para o https://, também nas imagens e arquivos.
- O laboratório (*.connect.lab) e o computador de teste não mudam.','archived',NULL,'2026-12-04 18:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.10', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-04 18:00:00') manual);
