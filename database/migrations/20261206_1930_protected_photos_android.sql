-- ADR 0776: foto do perfil (app do morador) e fotos da vistoria (Meu Dia) apareciam no iPhone e não no Android,
-- porque o Android pedia a imagem sem o login (401). ERP 1.9.41, app do morador 1.5.1, Meu Dia 1.5.1.
-- Só registra as versões em Studio > Versões. Idempotente; versões publicadas à mão no Studio não são alteradas.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.41','Fotos aparecendo no Android','Por que subiu: Correção. No Android a foto era salva, mas não aparecia.

O que mudou:
- A foto do perfil no app do morador e as fotos da vistoria no Meu Dia aparecem no Android como no iPhone.','archived',NULL,'2026-12-06 19:30:00'),
('morador','1.5.1','Foto do perfil no Android','Por que subiu: Correção. No Android a foto do perfil era salva, mas ficavam as iniciais.

O que mudou:
- A foto do perfil aparece no Android logo depois de tirar ou escolher.','archived',NULL,'2026-12-06 19:30:00'),
('meudia','1.5.1','Fotos da vistoria no Android','Por que subiu: Correção. No Android as fotos da vistoria eram salvas, mas não apareciam.

O que mudou:
- As fotos da vistoria aparecem no Android, na miniatura e na tela inteira.','archived',NULL,'2026-12-06 19:30:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.41', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-06 19:30:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.5.1', 'current', 'archived') WHERE product = 'morador' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'morador' AND created_by IS NOT NULL AND published_at > '2026-12-06 19:30:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.5.1', 'current', 'archived') WHERE product = 'meudia' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'meudia' AND created_by IS NOT NULL AND published_at > '2026-12-06 19:30:00') manual);
