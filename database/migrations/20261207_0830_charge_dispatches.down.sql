-- Reverte 20261207_0830 (ADR 0801): some o envio dos boletos pelo Talk. Os boletos e os e-mails já enviados ficam.
DROP TABLE IF EXISTS `erp_charge_dispatch_items`;
DROP TABLE IF EXISTS `erp_charge_dispatches`;
ALTER TABLE `erp_residents` DROP COLUMN IF EXISTS `whatsapp_opt_out`;
