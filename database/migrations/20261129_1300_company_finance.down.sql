-- Reverte a Minha empresa (ADR 0703); apaga as entradas, saídas e contas fixas da Connect.
DELETE rp FROM `access_role_permissions` rp JOIN `access_permissions` p ON p.id = rp.permission_id
  WHERE p.slug IN ('erp.company_finance.view','erp.company_finance.manage');
DELETE FROM `access_permissions` WHERE `slug` IN ('erp.company_finance.view','erp.company_finance.manage');
DROP TABLE IF EXISTS `company_entries`;
DROP TABLE IF EXISTS `company_bills`;
