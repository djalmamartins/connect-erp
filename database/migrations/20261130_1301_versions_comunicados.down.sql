-- Reverte o ADR 0735 em Studio > Versões: tira as versões desta migration e volta a atual de cada produto.
DELETE FROM movesos_versions WHERE created_by IS NULL AND (product,version) IN (('erp','1.7.0'),('app','1.6.0'),('morador','1.5.0'));
UPDATE movesos_versions SET status = IF(version = '1.6.0', 'current', 'archived') WHERE product = 'erp';
UPDATE movesos_versions SET status = IF(version = '1.5.0', 'current', 'archived') WHERE product = 'app';
UPDATE movesos_versions SET status = IF(version = '1.4.0', 'current', 'archived') WHERE product = 'morador';
