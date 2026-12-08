-- ADR 0771 (correção): o Meu Dia não dá mais erro 500 quando a migration 20261206_1600 ainda não rodou (ERP 1.9.37).
-- Só registra a versão em Studio > Versões. (A 1.9.36 é do convite do morador, PR #909.)
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.37','Meu Dia sem erro antes da atualização','Por que subiu: Correção. Na 1.9.35 o Meu Dia dava erro 500 quando a atualização do banco ainda não tinha rodado.

O que mudou:
- O Meu Dia abre mesmo antes da atualização do banco; só não guarda o dia original do fim de semana até ela rodar.','archived',NULL,'2026-12-06 17:40:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.37', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-06 17:40:00') manual);
