-- ERP 1.9.63: envio dos boletos do mês pelo WhatsApp oficial, agendado no ERP e feito pelo Talk (ADR 0800).
-- Só registra a versão em Studio > Versões. Idempotente; versão publicada à mão no Studio não é alterada.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.63','Boletos pelo WhatsApp','Por que subiu: Pedido do Djalma para mandar os boletos do mês pelo WhatsApp oficial, agendados no ERP.

O que mudou:
- Nova tela Cobrança › Envio pelo WhatsApp: prévia, agendar, acompanhar e cancelar o envio dos boletos do mês (ADR 0800).
- Novo campo "Recebe boleto pelo WhatsApp" no cadastro de proprietários e inquilinos (autorização da pessoa).
- O Connect Talk pega a lista na hora marcada, manda o PDF e o link de cada boleto e devolve o que foi entregue e lido.','archived',NULL,'2026-12-07 09:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.63', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-07 09:00:00') manual);
