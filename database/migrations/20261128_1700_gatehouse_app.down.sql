-- Reverte 20261128_1700 (ADR 0696). Chamados com origem "portaria" passam a "erp" antes de a origem sair.
DELETE rp FROM `access_role_permissions` rp JOIN `access_permissions` p ON p.id = rp.permission_id
WHERE p.slug IN ('erp.gatehouse_app.view','erp.gatehouse_app.manage');
DELETE FROM `access_permissions` WHERE `slug` IN ('erp.gatehouse_app.view','erp.gatehouse_app.manage');
UPDATE studio_support_tickets SET origin = 'erp' WHERE origin = 'portaria';
ALTER TABLE studio_support_tickets
    MODIFY COLUMN origin ENUM('helpdesk','erp','site','residents','api','talk') NOT NULL DEFAULT 'helpdesk';
ALTER TABLE `erp_deliveries` DROP INDEX IF EXISTS `idx_erp_deliveries_staff`, DROP COLUMN IF EXISTS `gatehouse_staff_id`;
ALTER TABLE `erp_access_logs` DROP INDEX IF EXISTS `idx_erp_access_logs_staff`, DROP COLUMN IF EXISTS `gatehouse_staff_id`;
DROP TABLE IF EXISTS `erp_gatehouse_logbook`;
DROP TABLE IF EXISTS `erp_gatehouse_shifts`;
DROP TABLE IF EXISTS `erp_gatehouse_devices`;
DROP TABLE IF EXISTS `erp_gatehouse_staff`;
