-- Reverte a continuação do ADR 0729: tira as versões desta migration e volta a atual de cada produto.
DELETE FROM movesos_versions WHERE created_by IS NULL AND (product,version) IN (('erp','1.6.0'),('studio','3.6.0'),('app','1.5.0'),('support','1.5.0'));
UPDATE movesos_versions SET status = IF(version = '1.5.0', 'current', 'archived') WHERE product = 'erp';
UPDATE movesos_versions SET status = IF(version = '3.5.0', 'current', 'archived') WHERE product = 'studio';
UPDATE movesos_versions SET status = IF(version = '1.4.0', 'current', 'archived') WHERE product = 'app';
UPDATE movesos_versions SET status = IF(version = '1.4.0', 'current', 'archived') WHERE product = 'support';
