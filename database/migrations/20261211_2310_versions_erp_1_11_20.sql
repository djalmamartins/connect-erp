-- ADR 0833: ERP 1.11.20. Conta nova: janela "Selecionar unidades" e "Conta e comprovante" lado a lado.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.20','Selecionar unidades na conta nova','Por que subiu: Pedido do Djalma (11/12): ao dividir uma conta entre as unidades, a lista de todas as unidades aparecia solta no formulário; e a parte de baixo, com o documento e o comprovante, estava grande e feia.

O que mudou:
- Na conta a pagar, conta a receber e lançamento novos, o campo Unidades tem o botão da casinha, que abre a janela Selecionar unidades.
- Na janela: Selecionar todas, busca por unidade, bloco ou nome, e a lista com a unidade, o bloco e o proprietário (e o inquilino).
- Confirmar mostra no campo as unidades escolhidas; Cancelar fecha sem mudar nada.
- Com duas ou mais unidades aparece Forma de divisão (valor para cada unidade ou dividir o valor entre elas).
- Conta e comprovante: documento e comprovante lado a lado, menores, e um embaixo do outro no celular.','archived',NULL,'2026-12-11 23:10:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.11.20', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-11 23:10:00') manual);
