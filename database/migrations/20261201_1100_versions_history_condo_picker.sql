-- ADR 0741: seletor de condomínio com busca na barra superior do ERP (ERP 1.9.0). Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.0','Pesquisar no seletor de condomínio','Por que subiu: Melhoria: achar o condomínio mais rápido quando a lista é grande.

O que mudou:
- Ao clicar no condomínio da barra superior abre uma lista com campo de pesquisa.
- Digite parte do nome (sem precisar de acento) e a lista filtra na hora; setas e Enter escolhem, Esc fecha.','archived',NULL,'2026-12-01 11:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.0', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-01 11:00:00') manual);
