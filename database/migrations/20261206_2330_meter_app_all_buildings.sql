-- ADR 0783: o app Leituras não achava o prédio que ainda não tinha relógio cadastrado (ele sumia da lista).
-- ERP 1.9.52, app Leituras 1.1.1. ADRs 0784, 0788 e 0794: vírgula automática, leitura ao mirar, foto quadrada e escolha da unidade, Leituras 1.2.0. Só registra as versões em Studio > Versões. Idempotente; versões publicadas à
-- mão no Studio não são alteradas.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.52','Prédio sem relógio no app Leituras','Por que subiu: Correção. O app Leituras dizia que não achou o prédio quando ele ainda não tinha relógio cadastrado.

O que mudou:
- O app mostra todos os prédios do acesso do leiturista; os sem relógio vêm no fim, com "sem relógio cadastrado".','archived',NULL,'2026-12-06 23:00:00'),
('leituras','1.1.1','Prédio sem relógio aparece','Por que subiu: Correção. O prédio sem relógio cadastrado sumia da lista.

O que mudou:
- O prédio aparece na lista e no Início, com o aviso para cadastrar os relógios no ERP em Operacional › Relógios.','archived',NULL,'2026-12-06 23:00:00'),
('leituras','1.2.0','Vírgula sozinha, leitura ao mirar e foto menor','Por que subiu: Melhoria pedida pelo Djalma.

O que mudou:
- Na água e no gás, a vírgula entra sozinha antes dos 3 últimos números ao digitar.
- No app instalado, é só mirar: o app lê os números e preenche sozinho (no Expo Go, digite).
- A foto guarda só o quadrado verde do relógio, bem menor.
- Você escolhe a unidade em quadrados na aba Prédio (Água, Gás ou os dois), subindo ou descendo o prédio, com busca e barra de progresso.
- Água e gás da mesma unidade lado a lado, com botões para trocar entre eles.
- Continua conectado e abre com Face ID ou digital.','archived',NULL,'2026-12-06 23:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

-- ERP: a versão mais recente fica como atual (a 1.9.53 do Expo Go, 20261206_2355, pode ter rodado antes desta).
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'erp' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'erp';
UPDATE movesos_versions SET status = IF(version = '1.2.0', 'current', 'archived') WHERE product = 'leituras' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'leituras' AND created_by IS NOT NULL AND published_at > '2026-12-06 23:00:00') manual);
