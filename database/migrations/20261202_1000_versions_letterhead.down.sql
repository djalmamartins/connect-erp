-- Reverte o ADR 0748 em Studio > Versões (volta a mais recente que sobrar, 1.9.5 ou 1.9.4).
DELETE FROM movesos_versions WHERE created_by IS NULL AND product = 'erp' AND version = '1.9.6';
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'erp' ORDER BY published_at DESC, id DESC LIMIT 1) latest), 'current', 'archived') WHERE product = 'erp';
