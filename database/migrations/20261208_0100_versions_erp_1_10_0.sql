-- ADR 0804: primeira versão de produção, ERP 1.10.0 (escolhida pelo Djalma em 07/12), e Portaria 1.2.0 (PR #932) em
-- Studio > Versões. Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.10.0','Primeira versão de produção','Por que subiu: Versão que vai para o servidor de produção (decisão do Djalma).

O que mudou:
- Reúne tudo da 1.9: condomínios, financeiro, cobrança com Inter e Pix, leituras, assembleias, documentos, Meu Dia, SAC e os apps.
- Segurança contra ataques e robôs, IP de origem dos webhooks do banco e segredo fora do log.
- Ponto a 30 metros do local, tarifa fixa da água também sem leitura no mês e tela do condomínio sem erro quando falta atualizar o banco.
- Daqui em diante: 1.10.1, 1.10.2...','archived',NULL,'2026-12-08 01:00:00'),
('portaria','1.2.0','Visual novo','Por que subiu: Melhoria pedida pelo Djalma.

O que mudou:
- Todas as telas do app da portaria com o visual novo aprovado nas prévias de 07/12.','archived',NULL,'2026-12-08 01:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.10.0', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-08 01:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.2.0', 'current', 'archived') WHERE product = 'portaria' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'portaria' AND created_by IS NOT NULL AND published_at > '2026-12-08 01:00:00') manual);
