-- ADR 0729 (continuação): versões que subiram depois do histórico de 29/11 (ADR 0730 e 0732).
-- Idempotente: pode rodar de novo; versões publicadas à mão no Studio não são alteradas.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.6.0','Equipe completa e uso dos aplicativos','Por que subiu: Melhoria: cadastro da equipe todo pelo ERP e um relatório de quem usa os aplicativos.

O que mudou:
- Ficha completa da equipe no ERP (foto, nascimento, gênero e endereço), sem precisar ir ao Studio.
- Câmera pequena no avatar do topo para trocar ou remover a foto, no lugar do quadro grande.
- Relatório Uso dos aplicativos: quem entrou, quem nunca entrou e por onde (iPhone, Android ou navegador).','archived',NULL,'2026-11-29 21:00:00'),
('studio','3.6.0','Câmera no avatar','Por que subiu: Melhoria no perfil e nos relatórios de acesso.

O que mudou:
- Câmera no avatar para trocar a foto; o quadro grande de foto saiu do perfil.
- Visitantes online mostram se a pessoa está no iPhone, no Android ou no computador, e quem está nos apps agora.','archived',NULL,'2026-11-29 21:00:00'),
('app','1.5.0','Câmera no avatar','Por que subiu: Melhoria no perfil do morador.

O que mudou:
- Câmera no avatar para trocar ou remover a foto, sem o quadro grande.','archived',NULL,'2026-11-29 21:00:00'),
('support','1.5.0','Câmera no avatar','Por que subiu: Melhoria no perfil da equipe do SAC.

O que mudou:
- Câmera no avatar para trocar ou remover a foto, sem o quadro grande.','archived',NULL,'2026-11-29 21:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.6.0', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-11-30 01:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '3.6.0', 'current', 'archived') WHERE product = 'studio' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'studio' AND created_by IS NOT NULL AND published_at > '2026-11-30 01:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.5.0', 'current', 'archived') WHERE product = 'app' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'app' AND created_by IS NOT NULL AND published_at > '2026-11-30 01:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.5.0', 'current', 'archived') WHERE product = 'support' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'support' AND created_by IS NOT NULL AND published_at > '2026-11-30 01:00:00') manual);
