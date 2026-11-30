-- Reverte o ADR 0736 em Studio > Versões.
DELETE FROM movesos_versions WHERE created_by IS NULL AND (product,version) IN (('erp','1.8.0'),('app','1.7.0'));
UPDATE movesos_versions SET status = IF(version = '1.7.0', 'current', 'archived') WHERE product = 'erp';
UPDATE movesos_versions SET status = IF(version = '1.6.0', 'current', 'archived') WHERE product = 'app';
