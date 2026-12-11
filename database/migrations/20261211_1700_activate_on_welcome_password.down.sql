-- Tira a marca do link de boas-vindas. As contas que a migration ativou continuam ativas (não há como saber quais eram).
ALTER TABLE `user_password_resets` DROP COLUMN IF EXISTS `activates_account`;
