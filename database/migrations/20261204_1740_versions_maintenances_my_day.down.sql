-- Reverte o ADR 0750 em Studio > Versões: a versão mais recente que sobrar volta a ser a atual.
DELETE FROM movesos_versions WHERE created_by IS NULL AND product = 'erp' AND version = '1.9.10';
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'erp' ORDER BY published_at DESC, id DESC LIMIT 1) latest), 'current', 'archived') WHERE product = 'erp';
