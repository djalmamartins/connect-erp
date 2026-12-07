-- ADR 0763 (ajuste): busca dos módulos Expo aquecida antes de compilar no Xcode 27 (ERP 1.9.21; a versão não passa da 1.9).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.21','Apps compilam no simulador do Xcode 27','Por que subiu: Correção: no Mac, a compilação do app do morador para o simulador parava com "Scanning for @ExpoModule classes did not complete".

O que mudou:
- O comando dos apps no simulador prepara a busca dos módulos do Expo antes de compilar e tenta de novo uma vez se falhar.
- Ao instalar os seis apps, um que não compile não impede os outros; no fim aparece a lista dos que faltaram.','archived',NULL,'2026-12-05 12:30:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.21', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-05 12:30:00') manual);
