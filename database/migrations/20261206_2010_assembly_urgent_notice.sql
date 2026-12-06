-- ADR 0779: prazos da convocação de assembleia por condomínio e convocação de urgência.
-- O Código Civil não fixa a antecedência do edital nem o intervalo entre as chamadas: vale a convenção
-- (art. 1.334, III). Os padrões (8 dias; urgência 1 dia) são só o ponto de partida de cada condomínio.
ALTER TABLE `condominiums`
  ADD COLUMN IF NOT EXISTS `assembly_notice_days` tinyint unsigned NOT NULL DEFAULT 8 COMMENT 'Antecedência mínima do edital, em dias (convenção; ADR 0779)',
  ADD COLUMN IF NOT EXISTS `assembly_urgent_notice_days` tinyint unsigned NOT NULL DEFAULT 1 COMMENT 'Antecedência mínima na convocação de urgência, em dias (ADR 0779)';

ALTER TABLE `erp_assemblies`
  ADD COLUMN IF NOT EXISTS `urgent` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Convocação de urgência, com prazo reduzido (ADR 0779)' AFTER `mode`,
  ADD COLUMN IF NOT EXISTS `urgent_reason` varchar(500) DEFAULT NULL COMMENT 'Motivo da urgência, impresso no edital (ADR 0779)' AFTER `urgent`;
