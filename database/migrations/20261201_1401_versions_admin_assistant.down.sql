-- Reverte o ADR 0744 em Studio > Versões.
DELETE FROM movesos_versions WHERE created_by IS NULL AND product = 'erp' AND version = '1.9.3';
UPDATE movesos_versions SET status = IF(version = '1.9.0', 'current', 'archived') WHERE product = 'erp';
