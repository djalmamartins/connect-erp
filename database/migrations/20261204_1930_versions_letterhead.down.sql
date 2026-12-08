-- Reverte o ADR 0754 em Studio > Versões (volta à mais recente que sobrar).
DELETE FROM movesos_versions WHERE created_by IS NULL AND product = 'erp' AND version = '1.9.13';
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'erp' ORDER BY published_at DESC, id DESC LIMIT 1) latest), 'current', 'archived') WHERE product = 'erp';
