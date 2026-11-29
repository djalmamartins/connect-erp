-- Desfaz 20261129_1500_company_finance_manager (ADR 0709).
DELETE rp FROM `access_role_permissions` rp
JOIN `access_roles` r ON r.id = rp.role_id
JOIN `access_permissions` p ON p.id = rp.permission_id
WHERE r.slug = 'manager' AND p.slug IN ('erp.company_finance.view','erp.company_finance.manage');

ALTER TABLE `company_entries` DROP COLUMN IF EXISTS `adjusted`;
