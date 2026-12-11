-- ADR 0826: ERP 1.11.18. Lista de presença da assembleia para assinar e pelo relatório do Google Meet.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.18','Lista de presença das assembleias','Por que subiu: Pedido do Djalma (11/12): lista de presença na assembleia, para assinar na presencial e montada pela equipe na online.

O que mudou:
- Novo cartão Lista de presença na Assembleia Virtual e na Listagem de presenças.
- Lista para assinar em PDF, em papel timbrado: dados da assembleia no alto e uma linha por proprietário e inquilino de cada unidade, com espaço para a assinatura.
- Assembleia online: a equipe adiciona cada participante (morador ou procurador), com data, hora, tempo de chamada e votação.
- Importar o relatório de presença do Google Meet (CSV) é opcional.
- Lista de presença online em PDF no modelo da ata: Unidade, Nome, Documento, Data, Hora, Tempo de chamada e Votação.
- Botão para registrar a presença das unidades da lista online, com a mesma regra do voto.','archived',NULL,'2026-12-11 22:45:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.11.18', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-11 22:45:00') manual);
