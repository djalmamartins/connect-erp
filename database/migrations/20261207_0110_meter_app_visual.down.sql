-- Reverte o ADR 0793 em Studio > Versões: tira as versões desta migration e a mais recente que sobrar volta a ser a atual.
DELETE FROM movesos_versions WHERE created_by IS NULL AND (product,version) IN (('erp','1.9.58'),('leituras','1.4.0'));
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'erp' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'erp';
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'leituras' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'leituras';
