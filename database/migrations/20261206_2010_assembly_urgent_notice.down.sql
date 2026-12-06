-- Reverte 20261206_2010_assembly_urgent_notice (ADR 0779). As assembleias de urgência continuam com as datas;
-- só o motivo e a marca saem.
ALTER TABLE `erp_assemblies`
  DROP COLUMN IF EXISTS `urgent_reason`,
  DROP COLUMN IF EXISTS `urgent`;
ALTER TABLE `condominiums`
  DROP COLUMN IF EXISTS `assembly_urgent_notice_days`,
  DROP COLUMN IF EXISTS `assembly_notice_days`;
