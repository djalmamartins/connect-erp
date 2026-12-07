-- Reverte o ADR 0789: apaga a tabela dos envios repetidos e tira o SAC 1.5.0 e o Meu Dia 1.6.0 de Studio > Versões.
DROP TABLE IF EXISTS `erp_app_idempotency`;
DELETE FROM movesos_versions WHERE created_by IS NULL AND (product,version) IN (('sac','1.5.0'),('meudia','1.6.0'));
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'sac' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'sac';
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'meudia' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'meudia';
