-- ADR 0763 (ajuste): os seis apps instalados direto pelo Xcode (ERP 1.9.23; a versão não passa da 1.9).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.23','Os seis apps no simulador','Por que subiu: Correção: ao instalar os seis apps no simulador, só o app do morador entrava; os outros não começavam.

O que mudou:
- Cada app é compilado e instalado direto pelo Xcode, um depois do outro, sem esperar o Expo.
- A busca dos módulos do Expo ganha até 10 minutos (o disco do Mac é lento na primeira vez).','archived',NULL,'2026-12-05 20:10:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.23', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-05 20:10:00') manual);
