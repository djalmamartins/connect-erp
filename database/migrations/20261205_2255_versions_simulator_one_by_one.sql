-- ADR 0763 (ajuste): instalar um app de cada vez no simulador (ERP 1.9.24; a versão não passa da 1.9).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.24','Um app de cada vez no simulador','Por que subiu: Melhoria: o Djalma pediu para instalar os apps no simulador um de cada vez.

O que mudou:
- Novo jeito: bash tools/apps/simulador.sh <app> --instalar compila e instala só aquele app e termina.
- Para usar os apps instalados, basta ligar as pontes: bash tools/apps/simulador.sh pontes.
- As dependências de cada app são reinstaladas sozinhas quando a instalação anterior ficou pela metade.','archived',NULL,'2026-12-05 22:55:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.24', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-05 22:55:00') manual);
