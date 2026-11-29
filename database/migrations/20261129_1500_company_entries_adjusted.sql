-- Minha empresa, ajustes do Djalma de 29/11 (ADR 0709): lançamento de conta fixa mudado à mão vale só para aquele mês,
-- a conta fixa não o sobrescreve mais. O acesso continua só do Desenvolvedor e do Administrador global.
ALTER TABLE `company_entries`
  ADD COLUMN IF NOT EXISTS `adjusted` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Mudado à mão só neste mês (conta fixa não sobrescreve)' AFTER `source_key`;
