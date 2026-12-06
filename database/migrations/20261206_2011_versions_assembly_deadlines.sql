-- ADR 0779: prazos da convocação de assembleia, convocação de urgência e Editar (ERP 1.9.45; a versão não passa da 1.9).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.45','Prazos e edição da convocação de assembleia','Por que subiu: Melhoria pedida pelo Djalma na convocação da assembleia.

O que mudou:
- Segunda chamada pelo menos 15 minutos depois na assembleia virtual e 30 minutos na presencial e na híbrida.
- Convocação de urgência (só extraordinária), com o motivo no edital e o prazo curto do condomínio.
- Prazos do edital no cadastro do condomínio (quadro Assembleias), conforme a convenção: padrão 8 dias e 1 dia na urgência.
- Botão Editar a assembleia no rascunho e na convocada; na convocada, mudar data, local ou pauta publica o edital retificado.
- Erro ao convocar aparece no cartão, com o botão Editar ali mesmo.','archived',NULL,'2026-12-06 20:11:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.45', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-06 20:11:00') manual);
