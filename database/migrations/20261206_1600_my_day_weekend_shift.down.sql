-- Reverte o ADR 0771: as tarefas já levadas para a sexta ficam onde estão, sem a data original; tira a versão 1.9.34.
ALTER TABLE `studio_calendar_events` DROP COLUMN IF EXISTS `shifted_from`;
DELETE FROM movesos_versions WHERE created_by IS NULL AND product = 'erp' AND version = '1.9.34';
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'erp' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'erp';
