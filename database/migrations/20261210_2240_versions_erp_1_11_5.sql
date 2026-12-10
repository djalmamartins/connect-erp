-- ADRs 0816 e 0817: ERP 1.11.5. Imagem de depoimento protegida e marcada "DP" na Biblioteca de mídia; Usuários do sistema sem condomínio cadastrado.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.5','Fotos dos depoimentos protegidas e lista de usuários na instalação nova','Por que subiu: Pedidos do Djalma (10/12): fotos em uso apagadas e Usuários do sistema vazio na produção.

O que mudou:
- Studio › Mídia: foto usada em depoimento aparece como DP e não pode ser apagada; a usada no blog continua como Em uso.
- A conferência de uso olha cada lugar separadamente, para uma falha não liberar a exclusão.
- ERP › Usuários do sistema: com nenhum condomínio cadastrado, a lista mostra a equipe (antes vinha vazia) e o Administrador global cria contas sem marcar condomínio.','archived',NULL,'2026-12-10 22:40:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.11.5', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-10 22:40:00') manual);
