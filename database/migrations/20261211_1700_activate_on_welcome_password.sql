-- ADR 0824: a conta da equipe fica ativa quando a pessoa cria a senha pelo link de boas-vindas, e conta inativa
-- não entra. Antes o login não olhava users.status, e o Studio mostrava "Inativo" para quem já usava o sistema.
-- Idempotente (a suíte reaplica as migrations).

-- 1. O link de boas-vindas (72 horas, ADR 0691/0710) é marcado; o "Esqueci a senha" não ativa a conta.
ALTER TABLE `user_password_resets`
  ADD COLUMN IF NOT EXISTS `activates_account` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = boas-vindas: criar a senha deixa a conta ativa (ADR 0824)' AFTER `requested_ip`;

-- 2. Quem já criou a senha e usa o sistema, mas ficou "Inativo" (registered), passa a ativo. Sem isto a regra nova
--    trancaria fora quem já entra hoje. Sinais de uso: 2FA confirmado, login registrado no log ou app ligado.
UPDATE `users` u SET u.`status` = 'confirmed'
WHERE u.`status` = 'registered'
  AND (EXISTS (SELECT 1 FROM `user_two_factor` t WHERE t.`user_id` = u.`id` AND t.`confirmed_at` IS NOT NULL)
    OR EXISTS (SELECT 1 FROM `app_log` l WHERE l.`users_id` = u.`id` AND l.`msg` = 'Realizou login')
    OR EXISTS (SELECT 1 FROM `erp_resident_app_tokens` a WHERE a.`user_id` = u.`id`));
