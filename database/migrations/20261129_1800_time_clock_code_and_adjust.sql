-- Ponto (ADR 0719):
-- 1. Código de ativação do app Connect Ponto à vista no ERP enquanto não é usado. Guardado cifrado (AES-256-GCM com
--    CONNECT_2FA_KEY), nunca em texto. Some ao ativar, ao gerar outro e ao desligar.
-- 2. Ajuste feito pelo gestor no ERP: requested_by guarda quem fez (NULL = pedido pela pessoa no app).
-- Só colunas novas, sem mexer em dado: idempotente.
ALTER TABLE `erp_time_clock_devices`
  ADD COLUMN IF NOT EXISTS `activation_code_enc` varbinary(96) DEFAULT NULL COMMENT 'Código de ativação cifrado, só enquanto vale (ADR 0719)' AFTER `activation_hash`;

ALTER TABLE `erp_time_clock_adjustments`
  ADD COLUMN IF NOT EXISTS `requested_by` int(10) unsigned DEFAULT NULL COMMENT 'Gestor que fez o ajuste no ERP; NULL = pedido pelo app (ADR 0719)' AFTER `reason`,
  ADD CONSTRAINT `fk_tcadj_requested_by` FOREIGN KEY IF NOT EXISTS (`requested_by`) REFERENCES `users` (`id`);
