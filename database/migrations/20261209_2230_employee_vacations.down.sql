-- Reverte 20261209_2230 (ADR 0809). ATENÇÃO: apaga as férias lançadas; guarde uma cópia antes (prazo de 5 anos).
DELETE rp FROM `access_role_permissions` rp JOIN `access_permissions` p ON p.id = rp.permission_id
WHERE p.slug IN ('erp.vacations.view','erp.vacations.manage');
DELETE FROM `access_permissions` WHERE `slug` IN ('erp.vacations.view','erp.vacations.manage');
DROP TABLE IF EXISTS `erp_employee_vacations`;
