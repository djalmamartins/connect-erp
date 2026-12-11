-- ADR 0830: ERP 1.11.17. Chamados: quem atende vê os do Talk e os atribuídos a si; contador e filtro "Meus".
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.17','Chamados para toda a equipe','Por que subiu: Pedido do Djalma (11/12): os chamados precisam aparecer para toda a equipe, atribuídos ou não, e cada um filtra os seus.

O que mudou:
- Quem atende chamados vê também os que chegam sem condomínio, como os do WhatsApp pelo Talk (antes só quem tinha aberto via).
- O chamado em que a pessoa é a responsável sempre aparece para ela, de qualquer condomínio.
- Novo contador e filtro "Meus" na lista de chamados: só os chamados em que você é o responsável.
- Os números do alto da lista contam o mesmo que a lista mostra.
- O aviso de chamado novo (sininho, celular e e-mail) vai para toda a equipe que atende, não só para quem tem nível de administrador.
- O app do SAC conta os mesmos chamados na Fila.','archived',NULL,'2026-12-11 19:15:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.11.17', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-11 19:15:00') manual);
