-- ADR 0736: comunicado também por e-mail, quando a equipe marca (decisão do Djalma em 30/11/2026).
-- Idempotente.
ALTER TABLE `erp_announcements`
  ADD COLUMN IF NOT EXISTS `send_email` tinyint(1) NOT NULL DEFAULT 0 AFTER `print_attachments_only`;
