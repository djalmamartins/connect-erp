-- Reverte o ADR 0736: o comunicado volta a sair só no app, no portal e no sininho.
ALTER TABLE `erp_announcements` DROP COLUMN IF EXISTS `send_email`;
