-- ADR 0812: na instalação do zero, o catálogo antigo 20260815_movesos_version_settings grava "Fundação Web/App/Studio/ERP"
-- (app e ERP com a versão "ALFA") com created_by = 1 e published_at = NOW(). Parecem versões escritas à mão e mais
-- novas que todo o histórico, e ficavam como atuais em Studio › Versões (ERP ALFA no lugar da 1.11.1).
-- Tira essas quatro linhas e deixa como atual a versão mais recente de cada produto. ERP 1.11.2.
DELETE FROM movesos_versions
WHERE product IN ('web','app','studio','erp')
  AND name IN ('Fundação Web','Fundação App','Fundação Studio','Fundação ERP')
  AND notes IN ('Versão inicial do site.','Versão inicial do aplicativo.','Versão inicial do Studio.','Versão inicial do ERP.');

INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.2','Studio › Versões certo na instalação do zero','Por que subiu: Conferência antes de subir a produção (10/12).

O que mudou:
- Na instalação do zero, Studio › Versões mostrava ERP e App como "ALFA". Agora a versão atual de cada sistema é a mais recente do histórico.','archived',NULL,'2026-12-10 18:40:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'web' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'web';
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'app' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'app';
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'studio' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'studio';
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'erp' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'erp';
