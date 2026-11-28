-- Reverte 20261128_1600 (ADR 0695). As fotos em storage/private/meter-readings ficam no disco: apague à mão se quiser.
ALTER TABLE `erp_meter_readings`
  DROP COLUMN IF EXISTS `longitude`,
  DROP COLUMN IF EXISTS `latitude`,
  DROP COLUMN IF EXISTS `photo_sha256`,
  DROP COLUMN IF EXISTS `photo_path`,
  DROP COLUMN IF EXISTS `notes`,
  DROP COLUMN IF EXISTS `ocr_reading`,
  DROP COLUMN IF EXISTS `source`;
