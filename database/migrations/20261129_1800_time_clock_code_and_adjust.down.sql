-- Reverte 20261129_1800 (ADR 0721): o código volta a aparecer só uma vez, na hora de gerar, e some a coluna de quem
-- fez o ajuste no ERP (os ajustes continuam guardados como aprovados).
ALTER TABLE `erp_time_clock_adjustments` DROP FOREIGN KEY IF EXISTS `fk_tcadj_requested_by`;
ALTER TABLE `erp_time_clock_adjustments` DROP COLUMN IF EXISTS `requested_by`;
ALTER TABLE `erp_time_clock_devices` DROP COLUMN IF EXISTS `activation_code_enc`;
