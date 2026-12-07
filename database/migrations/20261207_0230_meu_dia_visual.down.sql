-- Reverte o ADR 0797 em Studio > Versões: tira o Meu Dia 1.7.0 e o ERP 1.9.59 e a mais recente que sobrar volta a ser a atual.
DELETE FROM movesos_versions WHERE created_by IS NULL AND (product,version) IN (('meudia','1.7.0'),('erp','1.9.59'));
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'meudia' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'meudia';
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'erp' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'erp';
