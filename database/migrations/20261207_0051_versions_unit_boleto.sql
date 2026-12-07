-- ADR 0792: boleto único da unidade com a água e o gás já faturados e emissão em lote na Prévia, ERP 1.9.54 (a versão não passa da 1.9).
-- Só a linha de Studio > Versões. Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.54','Um boleto só por unidade','Por que subiu: Correção e melhoria pedidas pelo Djalma ("aqui devia já estar tudo junto").

O que mudou:
- Emitir boleto mostra uma linha por unidade, com a taxa, a água e o gás somados.
- Água e gás faturados antes da fatura do mês também entram no boleto da fatura, com o vencimento dela.
- Escolher a água ou o gás de uma unidade emite o boleto único da unidade.
- Na Prévia da cobrança do mês: marque as unidades conferidas e emita todos os boletos de uma vez.','archived',NULL,'2026-12-07 00:51:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = (SELECT v FROM (SELECT version AS v FROM movesos_versions WHERE product = 'erp' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-07 00:51:00') manual);
