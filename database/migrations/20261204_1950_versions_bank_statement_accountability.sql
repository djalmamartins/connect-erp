-- ADR 0756: extrato bancário do mês no fim da prestação de contas (ERP 1.9.15; a versão não passa da 1.9).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.15','Extrato bancário na prestação de contas','Por que subiu: Correção: pedido do teste do manual, a prestação de contas precisa terminar com o extrato bancário do mês.

O que mudou:
- Prestação de contas: no fim, o extrato bancário do mês de cada conta, com saldo anterior, créditos, débitos e saldo final.
- O extrato vem do banco (API do Inter ou arquivo OFX importado); sem extrato importado no mês, entram os movimentos lançados na conta, com o aviso.
- Se o saldo final do extrato do banco não bater com o livro caixa, o documento avisa para conferir a conciliação.','archived',NULL,'2026-12-04 19:50:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.15', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-04 19:50:00') manual);
