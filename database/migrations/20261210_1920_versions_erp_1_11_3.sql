-- ADR 0813: ERP 1.11.3. No host do ERP em produção os links e o login caíam em www./login (404).
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.3','ERP abre em www.connectcondominios.com.br/erp','Por que subiu: Correção no primeiro dia da produção (10/12).

O que mudou:
- erp.connectcondominios.com.br mandava para www.connectcondominios.com.br/login, que não existe (404). Agora o ERP abre em www.connectcondominios.com.br/erp e o endereço erp. leva para lá.
- As matérias do blog do site antigo podem ser trazidas para o site novo; os depoimentos entram como rascunho para conferir.','archived',NULL,'2026-12-10 19:20:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.11.3', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-10 19:20:00') manual);
