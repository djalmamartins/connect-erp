-- ADR 0763 (ajuste): o Simulador do iPhone abre pelo caminho dentro do Xcode (ERP 1.9.20; a versão não passa da 1.9).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.20','Simulador do iPhone abre pelo Xcode','Por que subiu: Correção: no Mac, o comando dos apps no simulador parava com "Unable to find application named Simulator".

O que mudou:
- O tools/apps/simulador.sh abre o Simulador pelo caminho dentro do Xcode.
- Se a janela não abrir, o iPhone do simulador continua ligado e os apps são instalados nele do mesmo jeito.','archived',NULL,'2026-12-05 09:40:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.20', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-05 09:40:00') manual);
