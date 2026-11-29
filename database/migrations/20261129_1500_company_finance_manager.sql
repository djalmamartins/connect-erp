-- Minha empresa, ajustes do Djalma de 29/11 (ADR 0709).
-- 1) Lançamento de conta fixa mudado à mão vale só para aquele mês: a conta fixa não o sobrescreve mais.
ALTER TABLE `company_entries`
  ADD COLUMN IF NOT EXISTS `adjusted` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Mudado à mão só neste mês (conta fixa não sobrescreve)' AFTER `source_key`;

-- 2) Acesso: Administrador global e Gerente (antes só Desenvolvedor e Administrador global).
INSERT IGNORE INTO `access_role_permissions` (`role_id`,`permission_id`)
SELECT r.id, p.id FROM `access_roles` r JOIN `access_permissions` p
WHERE r.slug = 'manager' AND p.slug IN ('erp.company_finance.view','erp.company_finance.manage');
