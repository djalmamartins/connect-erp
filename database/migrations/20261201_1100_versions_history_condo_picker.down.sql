-- Reverte o ADR 0741 em Studio > Versões.
DELETE FROM movesos_versions WHERE created_by IS NULL AND product = 'erp' AND version = '1.9.0';
UPDATE movesos_versions SET status = IF(version = '1.8.0', 'current', 'archived') WHERE product = 'erp';
