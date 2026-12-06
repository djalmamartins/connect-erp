-- ADR 0785: token CSRF na barra de atalhos dos lançamentos (copiar e excluir em lote). ERP 1.9.50; a versão não passa da 1.9.
-- (1.9.49 fica para o branch aberto do app Leituras.) Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.50','Excluir e copiar lançamentos marcados','Por que subiu: Correção de erro achado pelo Djalma.

O que mudou:
- Excluir lançamentos e Copiar lançamento(s) na lista de Lançamentos davam "Token CSRF ausente ou inválido." e não faziam nada.
- Agora as duas janelas mandam o token de segurança e a exclusão (cancelamento com motivo) e a cópia funcionam.','archived',NULL,'2026-12-06 22:50:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.50', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-06 22:50:00') manual);
