-- ADR 0816: ERP 1.11.5. Imagem de depoimento protegida e marcada "DP" na Biblioteca de mídia.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.5','Fotos dos depoimentos protegidas na Biblioteca de mídia','Por que subiu: Pedido do Djalma (10/12) depois de apagar fotos em uso.

O que mudou:
- Studio › Mídia: foto usada em depoimento aparece como DP e não pode ser apagada; a usada no blog continua como Em uso.
- A conferência de uso olha cada lugar separadamente, para uma falha não liberar a exclusão.','archived',NULL,'2026-12-10 22:40:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.11.5', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-10 22:40:00') manual);
