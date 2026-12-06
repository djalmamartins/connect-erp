-- ADR 0766: grupo "Agenda" do menu do ERP passa a se chamar "SAC" (ERP 1.9.27; a versão não passa da 1.9).
-- Só registra a versão em Studio > Versões. Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.27','Menu SAC','Por que subiu: Pedido do Djalma: o grupo Agenda do menu lateral passa a se chamar SAC.

O que mudou:
- No menu do ERP, o grupo com Atendimento, Equipe, Áreas comuns, Mudanças e Contratos e seguros agora se chama SAC, com o mesmo ícone de agenda.
- A Central de Ajuda e os textos das telas mostram o caminho novo (SAC > Atendimento > Chamados, por exemplo).
- Nenhum endereço mudou.','archived',NULL,'2026-12-06 14:05:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.27', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-06 14:05:00') manual);
