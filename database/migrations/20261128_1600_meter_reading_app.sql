-- App Leituras (ADR 0695): a leitura feita pelo celular guarda a foto do relógio, o número que o app leu na foto
-- (antes de a pessoa conferir), a observação, a origem e a posição do aparelho. O prédio é achado pelo ponto do
-- condomínio que a vistoria já usa (condominium_geolocations, ADR 0015). A foto fica na pasta privada
-- storage/private/meter-readings (ou no OneDrive, ADR 0374), regravada como JPEG sem EXIF.
-- Idempotente (a suíte reaplica as migrations a cada execução).
ALTER TABLE `erp_meter_readings`
  ADD COLUMN IF NOT EXISTS `source` enum('erp','app') NOT NULL DEFAULT 'erp' COMMENT 'Onde a leitura foi lançada (ADR 0695)' AFTER `entry_id`,
  ADD COLUMN IF NOT EXISTS `ocr_reading` decimal(12,3) DEFAULT NULL COMMENT 'Número lido na foto pelo app, antes da conferência (ADR 0695)' AFTER `source`,
  ADD COLUMN IF NOT EXISTS `notes` varchar(255) DEFAULT NULL COMMENT 'Observação de quem leu (ADR 0695)' AFTER `ocr_reading`,
  ADD COLUMN IF NOT EXISTS `photo_path` varchar(120) DEFAULT NULL COMMENT 'Foto do relógio, caminho relativo na área meter-readings (ADR 0695)' AFTER `notes`,
  ADD COLUMN IF NOT EXISTS `photo_sha256` char(64) DEFAULT NULL AFTER `photo_path`,
  ADD COLUMN IF NOT EXISTS `latitude` decimal(10,7) DEFAULT NULL COMMENT 'Posição do aparelho na leitura, como evidência (ADR 0695)' AFTER `photo_sha256`,
  ADD COLUMN IF NOT EXISTS `longitude` decimal(10,7) DEFAULT NULL AFTER `latitude`;
