-- Reverte 20261206_2010: remove as declarações de quitação do inquilino, volta a enum anterior e tira a 1.9.46 de Studio > Versões.
DELETE FROM `erp_unit_documents` WHERE `kind` = 'tenant_quittance';
ALTER TABLE `erp_unit_documents`
  MODIFY `kind` enum('debt_certificate','delinquency_declaration','quittance','consent_letter','receipt') NOT NULL;
DELETE FROM movesos_versions WHERE created_by IS NULL AND product = 'erp' AND version = '1.9.46';
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'erp' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'erp';
