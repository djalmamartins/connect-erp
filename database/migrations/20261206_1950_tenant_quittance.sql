-- Declaração de quitação do inquilino (ADR 0778): mais um tipo de documento da unidade (ADR 0044), emitido pela
-- equipe na tela Comprovante de quitação. Não é certidão negativa da unidade (a CND segue a regra do ADR 0638).
-- Idempotente (a suíte reaplica as migrations a cada execução). Sem permissão nova: usa erp.unit_documents.*.
ALTER TABLE `erp_unit_documents`
  MODIFY `kind` enum('debt_certificate','delinquency_declaration','quittance','consent_letter','receipt','tenant_quittance') NOT NULL;

-- Studio > Versões (ERP 1.9.42). Versões publicadas à mão no Studio não são alteradas.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.42','Certidão com o proprietário e quitação do inquilino','Por que subiu: Melhoria. A imobiliária pede a comprovação do inquilino, mesmo quando o proprietário tem débito.

O que mudou:
- A certidão negativa de débitos sai no modelo Termo de nada consta, com o nome e o CPF do proprietário.
- Nova Declaração de quitação do inquilino, na tela Comprovante de quitação: diz que o inquilino pagou todas as cotas dele no período da locação. Não é certidão da unidade.','archived',NULL,'2026-12-06 19:50:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.42', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-06 19:50:00') manual);
