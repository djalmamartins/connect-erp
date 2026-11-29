-- Reverte 20261129_1600 (ADR 0710): os telefones continuam; sai só a marcação de WhatsApp.
ALTER TABLE `users` DROP COLUMN IF EXISTS `phone_cell_whatsapp`;
ALTER TABLE `erp_residents` DROP COLUMN IF EXISTS `phone_whatsapp`;
