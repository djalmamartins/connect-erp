-- ADR 0793: visual novo do app Leituras e aviso do dia da leitura (dia 28, ou a sexta antes). ERP 1.9.58, Leituras 1.4.0.
-- Só registra as versões em Studio > Versões. Idempotente; versões publicadas à mão no Studio não são alteradas.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.58','Aviso do dia da leitura','Por que subiu: Melhoria pedida pelo Djalma.

O que mudou:
- Todo dia 28 às 8h, quem tem o app Leituras recebe no celular "Hoje é dia de leitura". Se o dia 28 cair no sábado ou no domingo, o aviso vem na sexta antes.','archived',NULL,'2026-12-07 01:10:00'),
('leituras','1.4.0','Visual novo','Por que subiu: Melhoria pedida pelo Djalma.

O que mudou:
- Início com "Bom dia" e o símbolo da Connect, um cartão do prédio com o anel do que já foi lido e o botão Continuar leitura.
- Na aba Prédio, Água, Gás e Os dois mostram quanto já foi lido; a busca tem a ordem ao lado e os quadrados ficaram maiores.
- Ao tocar numa unidade em Os dois, abre embaixo um cartão para a água e outro para o gás, com o lugar e a leitura anterior.
- A câmera escurece tudo fora do quadro, com cantos verdes e a dica em cima.
- Conferir com a foto grande, Anterior e Consumo lado a lado e o botão Confirmar e voltar à lista.
- Conta em lista e a trava do Face ID com o ícone do Leituras.
- Aviso no celular no dia 28 (ou na sexta antes) e textos sem "(s)".','archived',NULL,'2026-12-07 01:10:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.58', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-07 01:10:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.4.0', 'current', 'archived') WHERE product = 'leituras' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'leituras' AND created_by IS NOT NULL AND published_at > '2026-12-07 01:10:00') manual);
