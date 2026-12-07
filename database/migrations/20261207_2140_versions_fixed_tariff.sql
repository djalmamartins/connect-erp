-- ERP 1.9.65 com a ADR 0802 (tarifa fixa da água também para a unidade sem leitura no mês).
-- Só registra a versão em Studio > Versões. Idempotente; versões publicadas à mão no Studio não são alteradas.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.65','Tarifa fixa sem leitura','Por que subiu: Pedido do Djalma: a água de cada unidade na prévia é a tarifa fixa mais o consumo do mês.

O que mudou:
- Com leitura, o valor da água já era a tarifa fixa mais o consumo; continua igual.
- A unidade com relógio que ficou sem leitura no mês paga a tarifa fixa: aparece na Prévia da cobrança e o Faturar cobra (ADR 0802).
- A tela Leituras mostra "Sem leitura · tarifa fixa" e conta essas unidades no botão Faturar.','archived',NULL,'2026-12-07 21:40:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.65', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-07 21:40:00') manual);
