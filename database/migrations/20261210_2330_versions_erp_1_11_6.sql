-- ADR 0818: ERP 1.11.6. Ficha da equipe no ERP com os dados de quem o Admin global vê e não edita.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.6','Ficha da equipe com todos os dados','Por que subiu: Pedido do Djalma (10/12): conta criada no Studio aparecia no ERP só com nome e e-mail.

O que mudou:
- ERP › Usuários do sistema: o Administrador global vê CPF, celular, nascimento, endereço e o papel de quem ele não pode editar (outro Administrador global), só para leitura.','archived',NULL,'2026-12-10 23:30:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.11.6', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-10 23:30:00') manual);
