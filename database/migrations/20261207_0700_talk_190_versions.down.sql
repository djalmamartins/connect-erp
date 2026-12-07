-- Reverte o registro do Talk 1.9.0 e do ERP 1.9.62 em Studio > Versões; a mais recente que sobrar volta a ser a atual.
DELETE FROM movesos_versions WHERE created_by IS NULL AND (product,version) IN (('talk','1.9.0'),('erp','1.9.62'));
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'talk' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'talk';
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'erp' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'erp';
