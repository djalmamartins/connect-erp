-- ADR 0827: ERP 1.11.21. Recibo de prestação de serviço na despesa, para quem não emite nota fiscal.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.21','Recibo do prestador de serviço','Por que subiu: Pedido do Djalma (11/12): gerar o recibo para o prestador de serviço que não emite nota fiscal assinar.

O que mudou:
- Na despesa salva (Contas a pagar), o cartão Recibo do prestador gera o recibo com nome e CPF/CNPJ de quem prestou o serviço, o serviço, a data e a forma de pagamento.
- O valor é o da despesa, sai também por extenso, e o recibo vem no papel timbrado com a linha de assinatura.
- Cada recibo tem código de verificação, conferido na página pública de verificação de documentos.
- Um recibo válido por despesa; cancelar pede o motivo e libera a despesa para outro.
- A cópia assinada entra em Notas e comprovantes, no tipo Recibo, e vai para o livro caixa e a prestação de contas.','archived',NULL,'2026-12-11 23:20:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.11.21', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-11 23:20:00') manual);
