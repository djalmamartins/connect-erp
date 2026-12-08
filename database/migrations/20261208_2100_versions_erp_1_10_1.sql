-- ADR 0806: ERP 1.10.1 (Djalma, 08/12: "continuar versionando 1.10.1" com as contas fixas no Meu Dia e o agendamento
-- pelo WhatsApp, feito pelo Talk 1.10.0). As duas saem das notas da 1.10.0 e viram a 1.10.1 em Studio > Versões.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
UPDATE movesos_versions SET notes = 'Por que subiu: Versão que vai para o servidor de produção (decisão do Djalma).

O que mudou:
- Reúne tudo da 1.9: condomínios, financeiro, cobrança com Inter e Pix, leituras, assembleias, documentos, Meu Dia, SAC e os apps.
- Segurança contra ataques e robôs, IP de origem dos webhooks do banco e segredo fora do log.
- Ponto a 30 metros do local, tarifa fixa da água também sem leitura no mês e tela do condomínio sem erro quando falta atualizar o banco.
- Enviar aos moradores na Prévia da cobrança: boletos do mês por e-mail e pelo WhatsApp do Talk, aos poucos.'
WHERE product = 'erp' AND version = '1.10.0' AND created_by IS NULL;

INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.10.1','Contas fixas no Meu Dia e boletos agendados pelo WhatsApp','Por que subiu: Melhoria pedida pelo Djalma.

O que mudou:
- Contas fixas no Meu Dia de quem está no item Contas fixas do checklist, com as contas previstas dos meses à frente e o aviso ao meio-dia das contas sem baixa.
- Cobrança › Envio pelo WhatsApp: a equipe agenda o envio dos boletos do mês e o Connect Talk (1.10.0) manda pelo WhatsApp oficial, com o PDF e o botão Ver boleto, só para quem autorizou, e devolve enviado, entregue, lido ou falhou.','archived',NULL,'2026-12-08 21:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.10.1', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-08 21:00:00') manual);
