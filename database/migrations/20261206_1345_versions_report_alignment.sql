-- Studio > Versões (ERP 1.9.27; a versão não passa da 1.9): alinhamento das colunas nos relatórios em PDF (ADR 0766).
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.27','Colunas dos relatórios em PDF','Por que subiu: Melhoria: o Djalma pediu os relatórios em PDF com tudo à esquerda e só o dinheiro à direita, com R$.

O que mudou:
- Em todo PDF e relatório impresso: texto, datas, unidades, quantidades e percentuais à esquerda.
- Dinheiro à direita e sempre com R$ no formato brasileiro (R$ 1.234,56), com o título da coluna junto.
- Livro caixa e prestação de contas em PDF com R$ em todos os valores.
- PDF com muitas colunas com letra menor para caber inteiro na folha, sem cortar a direita.','archived',NULL,'2026-12-06 13:45:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.27', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-06 13:45:00') manual);
