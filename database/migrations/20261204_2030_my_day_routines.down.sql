-- Reverte o ADR 0758: tira o Feito das rotinas do Meu Dia e a versão 1.9.16; a versão mais recente que sobrar volta a ser a atual.
DROP TABLE IF EXISTS `my_day_routine_checks`;
DELETE FROM movesos_versions WHERE created_by IS NULL AND product = 'erp' AND version = '1.9.16';
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'erp' ORDER BY published_at DESC, id DESC LIMIT 1) latest), 'current', 'archived') WHERE product = 'erp';
