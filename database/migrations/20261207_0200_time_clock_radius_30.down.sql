-- Reverte a ADR 0798: o escritório volta a começar com 80 m. Os que estão em 30 m voltam para 80 m (30 era o mínimo
-- antes e ninguém tinha escolhido à mão).
ALTER TABLE `erp_time_clock_offices` MODIFY `radius_m` smallint(5) unsigned NOT NULL DEFAULT 80;
UPDATE `erp_time_clock_offices` SET `radius_m` = 80 WHERE `radius_m` = 30;
