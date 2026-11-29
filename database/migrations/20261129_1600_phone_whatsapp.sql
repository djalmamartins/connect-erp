-- Boas-vindas pelo WhatsApp (ADR 0710): marca se o telefone do cadastro é WhatsApp.
-- 1. Proprietários e inquilinos: phone_whatsapp ao lado do telefone.
-- 2. Equipe da Connect (users): phone_cell_whatsapp ao lado do celular.
-- Nada muda nos dados existentes: tudo nasce desmarcado. Idempotente (a suíte reaplica as migrations).
ALTER TABLE `erp_residents`
  ADD COLUMN IF NOT EXISTS `phone_whatsapp` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = o telefone é WhatsApp (ADR 0710)' AFTER `phone`;

ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `phone_cell_whatsapp` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = o celular é WhatsApp (ADR 0710)';
