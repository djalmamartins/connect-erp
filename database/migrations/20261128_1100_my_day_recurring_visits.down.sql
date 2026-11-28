-- Reverte 20261128_1100_my_day_recurring_visits (ADR 0689). As ocorrências já criadas ficam como compromissos comuns;
-- as visitas viram "Compromisso".
UPDATE `studio_calendar_events` SET `type` = 'meeting' WHERE `type` = 'visit';
ALTER TABLE `studio_calendar_events` DROP INDEX IF EXISTS `uq_calendar_recurrence_day`, DROP INDEX IF EXISTS `idx_calendar_type_condominium`,
    DROP COLUMN IF EXISTS `occurs_on`, DROP COLUMN IF EXISTS `recurrence_id`,
    MODIFY COLUMN `type` enum('meeting','task','deadline','support') NOT NULL DEFAULT 'meeting';
DROP TABLE IF EXISTS `my_day_recurrences`;
