-- ADR 0735: comunicado em papel timbrado, edital no editor e ata em PDF (ERP 1.7.0, app web 1.6.0, app do morador 1.5.0).
-- Idempotente: pode rodar de novo; versões publicadas à mão no Studio não são alteradas.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.7.0','Comunicado, edital e ata em papel timbrado','Por que subiu: Melhoria: comunicados, edital e ata no modelo da Connect.

O que mudou:
- Comunicado com anexos de até 10 MB, guardados no Disco Virtual, pasta Comunicados.
- Para quem: proprietário, inquilino, morador, síndico e conselho ou responsável financeiro.
- Fica no app até: o comunicado sai sozinho do app e do portal no dia seguinte.
- Um comunicado para vários condomínios de uma vez.
- Editar o comunicado sem avisar de novo.
- PDF em papel timbrado, com os anexos no fim (ou só os anexos).
- Edital da assembleia no editor antes de convocar, com PDF.
- Ata com observações e PDF com as linhas de assinatura.','archived',NULL,'2026-11-30 13:00:00'),
('app','1.6.0','Comunicado com anexos','Por que subiu: Melhoria no portal do morador.

O que mudou:
- Comunicado com o texto formatado, os anexos e o botão Ver em PDF.
- Cada pessoa vê só os comunicados do grupo dela.','archived',NULL,'2026-11-30 13:00:00'),
('morador','1.5.0','Comunicado com anexos','Por que subiu: Melhoria no app do morador.

O que mudou:
- Comunicado com os anexos e o botão Ver em PDF.
- Cada pessoa vê só os comunicados do grupo dela.','archived',NULL,'2026-11-30 13:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.7.0', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-11-30 13:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.6.0', 'current', 'archived') WHERE product = 'app' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'app' AND created_by IS NOT NULL AND published_at > '2026-11-30 13:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.5.0', 'current', 'archived') WHERE product = 'morador' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'morador' AND created_by IS NOT NULL AND published_at > '2026-11-30 13:00:00') manual);
