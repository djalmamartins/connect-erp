-- ADR 0736: comunicado também por e-mail (ERP 1.8.0, app web 1.7.0). Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.8.0','Comunicado também por e-mail','Por que subiu: Melhoria: o comunicado pode ir também por e-mail.

O que mudou:
- Caixa "Também enviar por e-mail" no comunicado, para as pessoas dos grupos escolhidos.
- Cada e-mail leva o link para a pessoa deixar de receber comunicados por e-mail.','archived',NULL,'2026-11-30 18:00:00'),
('app','1.7.0','Descadastrar comunicados por e-mail','Por que subiu: Melhoria no portal do morador.

O que mudou:
- Página para deixar de receber comunicados por e-mail, aberta pelo link do próprio e-mail.','archived',NULL,'2026-11-30 18:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.8.0', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-11-30 18:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.7.0', 'current', 'archived') WHERE product = 'app' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'app' AND created_by IS NOT NULL AND published_at > '2026-11-30 18:00:00') manual);
