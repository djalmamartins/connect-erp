-- ADR 0798: ponto a 30 m do local e visual novo do app Ponto. ERP 1.9.57 e Ponto 1.2.0; a versão do ERP não passa da 1.9.
-- (1.9.54 está nos PRs abertos #927 e #929.) Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.57','Ponto a 30 metros do local','Por que subiu: Melhoria pedida pelo Djalma.

O que mudou:
- O ponto dos funcionários só vale a até 30 metros do prédio (antes valia o raio da vistoria, de 150 metros).
- O escritório da Connect começa com 30 metros; dá para mudar em Ponto dos funcionários.
- Continua a folga pela precisão do GPS (até 30 metros) e o QR da portaria para quando o GPS falha dentro do prédio.','archived',NULL,'2026-12-07 02:00:00'),
('ponto','1.2.0','Visual novo','Por que subiu: Melhoria pedida pelo Djalma.

O que mudou:
- Ponto num cartão roxo com o local, a hora e o botão; o dia numa linha do tempo com as horas trabalhadas.
- Ativar com o código em quadrinhos; comprovante com aro dourado e o botão Compartilhar.
- Mês com barrinhas por dia, ajuste com os dias em botões e motivos prontos, comprovantes por dia e Conta com o raio desenhado.','archived',NULL,'2026-12-07 02:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.57', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-07 02:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.2.0', 'current', 'archived') WHERE product = 'ponto' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'ponto' AND created_by IS NOT NULL AND published_at > '2026-12-07 02:00:00') manual);
