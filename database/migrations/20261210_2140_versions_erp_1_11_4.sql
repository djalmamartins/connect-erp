-- ADR 0815: ERP 1.11.4. A Hostinger desliga exec/passthru/shell_exec; o deploy-check parava com erro fatal e o update.sh
-- voltava sempre para o commit anterior. Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.4','Atualização do servidor sem comandos bloqueados','Por que subiu: Correção no primeiro dia da produção (10/12).

O que mudou:
- A conferência antes de atualizar o servidor não depende mais de comandos que a hospedagem bloqueia; a atualização deixa de voltar sozinha para a versão anterior.
- A instalação do zero avisa os dois comandos que faltam quando a hospedagem não deixa um comando chamar outro.','archived',NULL,'2026-12-10 21:40:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.11.4', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-10 21:40:00') manual);
