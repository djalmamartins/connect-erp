-- Reverte 20261128_1800 (ADR 0697). ATENÇÃO: apaga as marcações de ponto; guarde uma cópia antes (prazo de 5 anos).
DELETE rp FROM `access_role_permissions` rp JOIN `access_permissions` p ON p.id = rp.permission_id
WHERE p.slug IN ('erp.time_clock.view','erp.time_clock.manage');
DELETE FROM `access_permissions` WHERE `slug` IN ('erp.time_clock.view','erp.time_clock.manage');
DROP TABLE IF EXISTS `erp_time_clock_qr_codes`;
DROP TABLE IF EXISTS `erp_time_clock_adjustments`;
DROP TABLE IF EXISTS `erp_time_clock_attempts`;
DROP TABLE IF EXISTS `erp_time_clock_punches`;
DROP TABLE IF EXISTS `erp_time_clock_devices`;
DROP TABLE IF EXISTS `erp_time_clock_offices`;
