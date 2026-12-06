-- ADR 0766 (correção): boleto impresso do Teste interno com código de barras (ERP 1.9.39; a versão não passa da 1.9).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.39','Código de barras no boleto de teste','Por que subiu: Correção: o Djalma viu o boleto impresso sem código de barras.

O que mudou:
- Boleto para imprimir do Teste interno sai com código de barras de teste (banco 000, não pagável), ao lado do QR Code do Pix.
- Boletos do banco continuam com o código de barras que o banco devolve.','archived',NULL,'2026-12-06 18:10:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.39', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-06 18:10:00') manual);
