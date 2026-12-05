-- ADR 0755: relatório Comparativo mês a mês (ERP 1.9.14; a versão não passa da 1.9).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.14','Comparativo mês a mês','Por que subiu: Melhoria: o comparativo de contas mês a mês que faltava na conferência dos relatórios.

O que mudou:
- Relatórios › Financeiros › Comparativo mês a mês: saldo anterior de cada conta bancária, receitas e despesas por conta do plano (com total e média) e saldo atual, um mês por coluna, até 12 meses, pelo caixa.','archived',NULL,'2026-12-04 20:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.14', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-04 20:00:00') manual);
