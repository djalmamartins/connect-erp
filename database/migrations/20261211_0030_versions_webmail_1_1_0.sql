-- ADR 0820: Webmail 1.1.0. Visual claro e sem verificação em duas etapas.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('webmail','1.1.0','Visual claro','Por que subiu: Pedido do Djalma (10/12): tirar os dois fatores e melhorar o visual, com botões separados e sem ser todo verde.

O que mudou:
- Entrada só com usuário e senha (sem o código do celular); o limite de tentativas continua.
- Caixa clara: verde só no e-mail aberto, no Criar e-mail e nos contadores.
- Botões da barra separados, "Responder a todos" inteiro e fonte do ERP também no texto do e-mail.','archived',NULL,'2026-12-11 00:30:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.1.0', 'current', 'archived') WHERE product = 'webmail' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'webmail' AND created_by IS NOT NULL AND published_at > '2026-12-11 00:30:00') manual);
