-- ADR 0819: ERP 1.11.7. Enviar boas-vindas na equipe, também para outro Administrador global.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.7','Enviar boas-vindas na equipe','Por que subiu: Pedido do Djalma (10/12): "na equipe poderia ter enviar boas vindas".

O que mudou:
- ERP › Usuários do sistema: botão Enviar boas-vindas (e-mail com o link de criar a senha, 72 horas) e Boas-vindas pelo WhatsApp na lista e na ficha.
- O Administrador global também envia para outro Administrador global, que ele não edita.','archived',NULL,'2026-12-10 23:50:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.11.7', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-10 23:50:00') manual);
