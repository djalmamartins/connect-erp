-- ADR 0750: manutenções agendadas no Meu Dia de toda a equipe (ERP 1.9.10; a versão não passa da 1.9, regra do Djalma em 01/12/2026).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.10','Manutenções no Meu Dia','Por que subiu: Melhoria: pedido do Djalma para todo mundo lembrar das manutenções agendadas.

O que mudou:
- Toda manutenção agendada aparece no Meu Dia de toda a equipe, no dia da data prevista, só dos condomínios do acesso de cada pessoa.
- A visão Semana do Meu Dia e o app Meu Dia mostram as manutenções de cada dia.
- Manutenção que passou da data sem ser concluída fica em vermelho em Ficou para trás até alguém concluir.','archived',NULL,'2026-12-04 17:40:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.10', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-04 17:40:00') manual);
