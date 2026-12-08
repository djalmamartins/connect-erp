-- ADR 0751: relatórios que faltavam na conferência com o sistema anterior (ERP 1.9.9; a versão não passa da 1.9).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.9','Relatórios que faltavam','Por que subiu: Melhoria: o Djalma conferiu os relatórios do sistema anterior e pediu os que faltavam.

O que mudou:
- Relatórios › Gerais › Configurações de cobrança: vencimento, multa, juros, correção e quebra de acordo de todos os condomínios.
- Relatórios › Gerais › Lista de protocolo: pessoas de cada unidade com espaço para assinatura e data.
- Relatórios › Gerais › Avisos de atraso enviados: o histórico dos avisos de 10, 15, 30, 45 e 60 dias.
- Consumo (Unidade): mês a mês, com a leitura anterior e a atual.
- Relatório de unidades: bloco, proprietário, inquilino e o filtro das salas vazias.
- Relatório de condomínios: endereço, síndico e fim do mandato. Ocorrências: número e quem registrou. Boletos: gerado em e competência.','archived',NULL,'2026-12-04 17:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.9', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-04 17:00:00') manual);
