-- ADR 0749: conta e comprovante no lançamento e na prestação de contas (ERP 1.9.7; a versão não passa da 1.9).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.7','Conta e comprovante na prestação de contas','Por que subiu: Correção: no teste do manual faltou anexar a conta e o comprovante ao lançar a despesa.

O que mudou:
- Novo lançamento, conta a pagar ou a receber: campos para o documento (boleto, conta ou nota fiscal) e o comprovante de pagamento, já ao salvar.
- Dar baixa na linha: dá para anexar o comprovante do banco na mesma hora.
- Prestação de contas: cada despesa sai com o documento e logo em seguida o comprovante, também quando a conta está em PDF; foto depois de um PDF vira página própria.
- Link da prestação de contas para os moradores: a mesma ordem (documento e depois o comprovante).','archived',NULL,'2026-12-04 16:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.7', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-04 16:00:00') manual);
