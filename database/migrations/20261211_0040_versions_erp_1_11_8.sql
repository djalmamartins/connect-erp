-- ADR 0821: ERP 1.11.8. Biblioteca de mídia do Studio com miniaturas menores e páginas.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.8','Biblioteca de mídia com miniaturas menores e páginas','Por que subiu: Pedido do Djalma (11/12): paginação na biblioteca de mídia e miniaturas pela metade do tamanho.

O que mudou:
- Studio › Mídia: miniaturas com metade do tamanho (10 por linha) e 50 por página, com as páginas em /studio/media/p/2.
- Janela Escolha uma imagem: mostra todas as imagens (antes só as 120 mais novas), 60 por vez com Anterior e Próxima; a busca procura em todas.','archived',NULL,'2026-12-11 00:40:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.11.8', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-11 00:40:00') manual);
