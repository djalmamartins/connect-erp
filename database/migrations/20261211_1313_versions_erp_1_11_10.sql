-- ADR 0823: ERP 1.11.10. Abrir chamado com o solicitante no topo, preenchido pela pessoa escolhida, a chavinha "Sou eu" e uma só rolagem.
-- Idempotente; versões e notas escritas à mão no Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.11.10','Solicitante preenchido sozinho no chamado','Por que subiu: Pedido do Djalma (11/12): abrir chamado mais rápido, buscando quem pediu no cadastro.

O que mudou:
- SAC › Atendimento › Chamados › Abrir chamado: nome, e-mail e telefone de quem pediu ficam no alto. Ao digitar o nome, aparecem a equipe e os moradores cadastrados; escolhendo, o e-mail, o telefone, o condomínio e a unidade vêm sozinhos.
- Pessoa em mais de um condomínio: a lista de condomínios mostra só os dela, e a de unidades só as dela no condomínio escolhido.
- "Quem pediu" virou a chavinha "Sou eu": ligada, nome, e-mail e telefone somem.
- Quem não está cadastrado continua sendo digitado à mão.
- A janela Abrir chamado ocupa quase a tela toda, com uma só barra de rolagem, em duas colunas na tela larga.','archived',NULL,'2026-12-11 13:13:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.11.10', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-11 13:13:00') manual);
