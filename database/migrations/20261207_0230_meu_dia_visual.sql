-- ADR 0797: visual novo do app Meu Dia 1.7.0 e a Central de Ajuda dele, ERP 1.9.59. Só registra as versões em Studio > Versões.
-- Idempotente; versões publicadas à mão no Studio não são alteradas.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.59','Ajuda do app Meu Dia novo','Por que subiu: Melhoria pedida pelo Djalma.

O que mudou:
- Os artigos do app Meu Dia na Central de Ajuda foram reescritos para o visual novo, com fotos novas das telas.','archived',NULL,'2026-12-07 02:30:00'),
('meudia','1.7.0','Visual novo','Por que subiu: Melhoria pedida pelo Djalma.

O que mudou:
- Hoje abre com "Bom dia" e o seu nome, os 7 dias cabem na tela e um cartão azul mostra quantos compromissos já foram feitos e o próximo.
- As atrasadas ficam numa caixa curta, uma linha cada, com quem está e há quantos dias.
- A agenda tem uma linha dourada marcando a hora de agora.
- Contas, rotinas, vistorias, chamados e o resto do dia viram blocos de "Também hoje" que abrem a lista.
- Semana com barras dos dias e dias livres numa linha só.
- Nova tarefa em blocos (Quando, Para quem, Repetir) com o Salvar sempre à vista.
- Visitas da quinzena com a lista de prédios primeiro e o Agendar numa barra embaixo.
- Conta e trava do Face ID iguais às do SAC e do Leituras.','archived',NULL,'2026-12-07 02:30:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.7.0', 'current', 'archived') WHERE product = 'meudia' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'meudia' AND created_by IS NOT NULL AND published_at > '2026-12-07 02:30:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.9.59', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-07 02:30:00') manual);
