-- Reverte a NFS-e do condomínio (ADR 0764): apaga notas, certificados e situações fiscais, a inscrição do IPTU da
-- unidade, as permissões e a versão 1.9.25 em Studio > Versões.
DELETE FROM movesos_versions WHERE created_by IS NULL AND product = 'erp' AND version = '1.9.25';
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'erp' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'erp';
DELETE rp FROM `access_role_permissions` rp JOIN `access_permissions` p ON p.id = rp.permission_id WHERE p.slug IN ('erp.nfse.view','erp.nfse.manage');
DELETE FROM `access_permissions` WHERE `slug` IN ('erp.nfse.view','erp.nfse.manage');
DELETE FROM `erp_settings` WHERE `setting_key` = 'system.nfse_production';
ALTER TABLE `erp_units` DROP COLUMN IF EXISTS `iptu_registration`;
DROP TABLE IF EXISTS `erp_nfse_documents`;
DROP TABLE IF EXISTS `erp_nfse_profiles`;
DROP TABLE IF EXISTS `erp_nfse_certificates`;
