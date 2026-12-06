-- ADR 0774: prints da Central de Ajuda na mesma trava do testar-main, servidor dos prints religado e base fictícia completa (ERP 1.9.39).
-- Só registra a versão em Studio > Versões.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.39','Teste da main e prints sem atropelo','Por que subiu: Correção. O teste da main e os prints da Central de Ajuda rodaram juntos no Mac e um derrubou o outro.

O que mudou:
- Os prints da Central de Ajuda não rodam mais junto com o teste da main: um espera o outro.
- Se o servidor dos prints cair no meio, ele volta sozinho e só os prints que faltaram são tirados de novo.
- Artigos de Usuários do Sistema e Como o sistema funciona atualizados, com os prints que faltavam.','archived',NULL,'2026-12-06 19:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.39', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-06 19:00:00') manual);
