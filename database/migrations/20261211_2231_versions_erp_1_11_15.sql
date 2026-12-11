-- ADR 0828: ERP 1.11.15. Atas e editais assinados com certificado digital, só pelo Administrador global.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.15','Atas e editais assinados com certificado digital','Por que subiu: Pedido do Djalma (11/12): ata, edital e tudo que leva a assinatura do síndico e da administradora gerado só pelo Administrador global, já assinado com certificado digital.

O que mudou:
- Nova tela Comunicação › Documentos assinados, só para o Administrador global.
- A ata e o edital da assembleia saem em PDF já assinados (padrão PAdES, ICP-Brasil) com o certificado A1 da Connect e o do condomínio, os mesmos da nota fiscal.
- Quem mais assina (presidente e secretário da mesa, o síndico em nome próprio) recebe um link, assina pelo gov.br ou com o próprio certificado e devolve o PDF. O sistema confere se o arquivo é o mesmo e se a assinatura vale.
- O certificado pessoal do síndico nunca fica no sistema (a lei manda que a chave seja só do titular).
- Cada assinatura vira uma versão nova do PDF; nenhuma é apagada.
- O PDF da ata com linhas de assinatura agora sai só pelo Administrador global.','archived',NULL,'2026-12-11 22:31:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.11.15', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-11 22:31:00') manual);
